<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

include("configpass.php");

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die(json_encode(['error' => 'Ошибка подключения к базе данных']));
}

function getCurrentUser($pdo) {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    $stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND is_active = TRUE");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function checkAccess($user, $requiredRole = 'employee') {
    if (!$user) return false;
    
    $roleHierarchy = [
        'employee' => 1,
        'manager' => 2,
        'deputy' => 3,
        'admin' => 4
    ];
    
    if (!isset($roleHierarchy[$user['role']]) || !isset($roleHierarchy[$requiredRole])) {
        return false;
    }
    
    return $roleHierarchy[$user['role']] >= $roleHierarchy[$requiredRole];
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

switch ($action) {
    case 'add_employee':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $lastName = $_POST['last_name'] ?? '';
        $firstName = $_POST['first_name'] ?? '';
        $phone = preg_replace('/[^0-9]/', '', $_POST['phone'] ?? ''); // Оставляем только цифры
        $plainPassword = $_POST['password'] ?? '';
        $store = $_POST['store'] ?? '';
		$additionalStore = $_POST['additional_store'] ?? null;
		$additionalStore2 = $_POST['additional_store_2'] ?? null;
		$role = $_POST['role'] ?? 'employee';
        
        if (empty($lastName) || empty($firstName) || empty($phone) || empty($plainPassword) || empty($store)) {
            echo json_encode(['error' => 'Все поля обязательны для заполнения']);
            exit;
        }
        
        try {
            // Проверяем, нет ли уже сотрудника с таким телефоном
            $stmt = $pdo->prepare("SELECT id FROM employees WHERE phone = ?");
            $stmt->execute([$phone]);
            if ($stmt->fetch()) {
                echo json_encode(['error' => 'Сотрудник с таким телефоном уже существует']);
                exit;
            }
            
            // Добавляем сотрудника (пароль в открытом виде)
			$additionalStore = !empty($additionalStore) ? $additionalStore : null;
			$additionalStore2 = !empty($additionalStore2) ? $additionalStore2 : null;
			
            $stmt = $pdo->prepare("
				INSERT INTO employees (last_name, first_name, phone, password, store, additional_store, additional_store_2, role, created_by, is_active)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
			");
			$stmt->execute([$lastName, $firstName, $phone, $plainPassword, $store, $additionalStore, $additionalStore2, $role, $user['id']]);
            // Загрузка фото сотрудника
			if (isset($_FILES['employee_photo']) && $_FILES['employee_photo']['error'] === UPLOAD_ERR_OK) {
				$uploadDir = 'employees/';
				if (!file_exists($uploadDir)) {
					mkdir($uploadDir, 0777, true);
				}
				$photoPath = $uploadDir . $pdo->lastInsertId() . '.jpg';
				move_uploaded_file($_FILES['employee_photo']['tmp_name'], $photoPath);
			}
            echo json_encode([
                'success' => true,
                'message' => 'Сотрудник успешно добавлен',
                'employee_id' => $pdo->lastInsertId()
            ]);
            
        } catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка при добавлении сотрудника: ' . $e->getMessage()]);
        }
        break;
        
    case 'get_employees':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $stmt = $pdo->query("
            SELECT e.*, 
                   CONCAT(ce.last_name, ' ', ce.first_name) as creator_name,
                   CASE e.role 
                     WHEN 'admin' THEN 'Директор'
                     WHEN 'deputy' THEN 'Заместитель'
                     WHEN 'manager' THEN 'Менеджер'
                     ELSE 'Продавец'
                   END as role_name
            FROM employees e 
            LEFT JOIN employees ce ON ce.id = e.created_by 
            ORDER BY e.is_active DESC, e.last_name, e.first_name
        ");
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Получаем статистику
        $stmt = $pdo->query("SELECT COUNT(*) as total FROM employees");
        $total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as active FROM employees WHERE is_active = TRUE");
        $active = $stmt->fetch(PDO::FETCH_ASSOC)['active'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as reports FROM reportsnew");
        $reports = $stmt->fetch(PDO::FETCH_ASSOC)['reports'];
        
        echo json_encode([
            'employees' => $employees,
            'total_employees' => $total,
            'active_employees' => $active,
            'inactive_employees' => $total - $active,
            'reports_count' => $reports
        ]);
        break;
        
    case 'toggle_employee':
		$user = getCurrentUser($pdo);
		if (!$user || !checkAccess($user, 'manager')) {
			echo json_encode(['error' => 'Доступ запрещён']);
			exit;
		}
		
		$employeeId = $_POST['employee_id'] ?? 0;
		$newStatus = $_POST['new_status'] ?? 0;
		
		if (!$employeeId) {
			echo json_encode(['error' => 'Не указан ID сотрудника']);
			exit;
		}
		
		// Проверяем, существует ли сотрудник
		$stmt = $pdo->prepare("SELECT id FROM employees WHERE id = ?");
		$stmt->execute([$employeeId]);
		if (!$stmt->fetch()) {
			echo json_encode(['error' => 'Сотрудник не найден']);
			exit;
		}
		
		// Обновляем статус
		$stmt = $pdo->prepare("UPDATE employees SET is_active = ? WHERE id = ?");
		$stmt->execute([$newStatus, $employeeId]);
		
		$statusText = $newStatus ? 'активен' : 'заблокирован';
		echo json_encode([
			'success' => true,
			'message' => 'Статус сотрудника изменён. Теперь он ' . $statusText
		]);
		break;
        
    case 'check_today_report':
        $user = getCurrentUser($pdo);
        if (!$user) {
            echo json_encode(['error' => 'Не авторизован']);
            exit;
        }
        
        $today = date('Y-m-d');
        $stmt = $pdo->prepare("
            SELECT r.* 
            FROM reportsnew r 
            WHERE r.employee_id = ? AND r.report_date = ?
            ORDER BY r.created_at DESC 
            LIMIT 1
        ");
        $stmt->execute([$user['id'], $today]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
                
        if ($report) {
            // Получаем историю изменений
            $stmt = $pdo->prepare("
                SELECT rh.*, e.last_name, e.first_name 
                FROM report_history rh 
                LEFT JOIN employees e ON e.id = rh.changed_by 
                WHERE rh.report_id = ? 
                ORDER BY rh.changed_at DESC
            ");
            $stmt->execute([$report['id']]);
            $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Получаем последние отчёты
            $stmt = $pdo->prepare("
                SELECT * FROM reportsnew 
                WHERE employee_id = ? 
                ORDER BY report_date DESC 
                LIMIT 10
            ");
            $stmt->execute([$user['id']]);
            $lastReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'exists' => true,
                'id' => $report['id'],
                'report_date' => $report['report_date'],
                'store' => $report['store'],
                'cash_start' => $report['cash_start'],
                'cash_end' => $report['cash_end'],
                'purchase' => $report['purchase'],
                'purchase_comment' => $report['purchase_comment'] ?? '',
                'expense' => $report['expense'],
                'expense_comment' => $report['expense_comment'] ?? '',
                'income' => $report['income'],
                'encashment' => $report['encashment'],
                'revenue' => $report['revenue'],
                'cashless' => $report['cashless'],
				'co2_full' => $report['co2_full'] ?? 0,
				'co2_empty' => $report['co2_empty'] ?? 0,
				'nitrogen_full' => $report['nitrogen_full'] ?? 0,
				'nitrogen_empty' => $report['nitrogen_empty'] ?? 0,
                'stores' => $stores,
                'history' => $history,
                'last_reports' => $lastReports
            ]);
        } else {
            // Получаем последние отчёты
            $stmt = $pdo->prepare("
                SELECT * FROM reportsnew 
                WHERE employee_id = ? 
                ORDER BY report_date DESC 
                LIMIT 10
            ");
            $stmt->execute([$user['id']]);
            $lastReports = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'exists' => false,
                'stores' => $stores,
                'user_store' => $user['store'],
                'last_reports' => $lastReports
            ]);
        }
        break;
        
    case 'save_report':
        $user = getCurrentUser($pdo);
        if (!$user) {
            echo json_encode(['error' => 'Не авторизован']);
            exit;
        }
        
        $reportId = $_POST['report_id'] ?? null;
        $reportDate = $_POST['report_date'] ?? date('Y-m-d');
        $storeName = $_POST['store'] ?? $user['store'];
		
		// Получаем ID магазина по имени
		$stmt = $pdo->prepare("SELECT id FROM stores WHERE name = ? AND is_active = 1");
		$stmt->execute([$storeName]);
		$storeData = $stmt->fetch(PDO::FETCH_ASSOC);
		$store = $storeData ? $storeData['id'] : 0;
        
		$employeeId = $_POST['employee_id'] ?? $user['id'];
		// Проверить доступ: если пытается отправить за другого, нужны права manager
		if ($employeeId != $user['id'] && !checkAccess($user, 'manager')) {
			echo json_encode(['error' => 'Доступ запрещён']);
			exit;
		}
		// Проверяем, что поля баллонов заполнены (могут быть 0)
		if (!isset($_POST['co2_full']) || !isset($_POST['co2_empty']) || 
			!isset($_POST['nitrogen_full']) || !isset($_POST['nitrogen_empty'])) {
			echo json_encode(['error' => 'Необходимо указать количество баллонов (укажите 0, если их нет)']);
			exit;
		}
        $data = [
            'cash_start' => (int)($_POST['cash_start'] ?? 0),
            'purchase' => (int)($_POST['purchase'] ?? 0),
            'purchase_comment' => $_POST['purchase_comment'] ?? '',
            'expense' => (int)($_POST['expense'] ?? 0),
            'expense_comment' => $_POST['expense_comment'] ?? '',
            'income' => (int)($_POST['income'] ?? 0),
            'encashment' => (int)($_POST['encashment'] ?? 0),
            'revenue' => (int)($_POST['revenue'] ?? 0),
            'cashless' => (int)($_POST['cashless'] ?? 0),
            'cash_end' => (int)($_POST['cash_end'] ?? 0),
			'co2_full' => (int)($_POST['co2_full'] ?? 0),
			'co2_empty' => (int)($_POST['co2_empty'] ?? 0),
			'nitrogen_full' => (int)($_POST['nitrogen_full'] ?? 0),
			'nitrogen_empty' => (int)($_POST['nitrogen_empty'] ?? 0),
            'employee_id' => $employeeId,
            'store' => $store,
            'report_date' => $reportDate
        ];
        
        try {
            $pdo->beginTransaction();
            
            if ($reportId) {
                // Редактирование существующего отчёта
                $stmt = $pdo->prepare("
                    UPDATE reportsnew 
                    SET cash_start = ?, purchase = ?, purchase_comment = ?, expense = ?, expense_comment = ?,
						co2_full = ?, co2_empty = ?, nitrogen_full = ?, nitrogen_empty = ?, 
                        income = ?, encashment = ?, revenue = ?, cashless = ?, cash_end = ?, 
                        store = ?, report_date = ?, updated_at = NOW() 
                    WHERE id = ? AND employee_id = ?
                ");
                $stmt->execute([
                    $data['cash_start'], $data['purchase'], $data['purchase_comment'], $data['expense'],
					$data['co2_full'], $data['co2_empty'], $data['nitrogen_full'], $data['nitrogen_empty'],
                    $data['expense_comment'], $data['income'], $data['encashment'], $data['revenue'],
                    $data['cashless'], $data['cash_end'], $data['store'], $data['report_date'],
                    $reportId, $user['id']
                ]);
                
                $message = "Отчёт успешно обновлён";
            } else {
                // Создание нового отчёта
                $stmt = $pdo->prepare("
                    INSERT INTO reportsnew (employee_id, report_date, store, cash_start, purchase, purchase_comment, 
						expense, expense_comment, income, encashment, revenue, cashless, cash_end, co2_full, co2_empty, nitrogen_full, nitrogen_empty)
					VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $data['employee_id'], $data['report_date'], $data['store'], $data['cash_start'],
					$data['purchase'], $data['purchase_comment'], $data['expense'], $data['expense_comment'],
					$data['income'], $data['encashment'], $data['revenue'], $data['cashless'], $data['cash_end'],
					$data['co2_full'], $data['co2_empty'], $data['nitrogen_full'], $data['nitrogen_empty']
                ]);
                // Создание нового старого отчёта
                $stmt = $pdo->prepare("
                    INSERT INTO report_avtik (otvetstvennyi, data_report, shop, kassa_ytro, zakypka, purchase_comment, 
                        rashod, expense_comment, prihod, inkassaciya, virychka, bn, kassa_vecher)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $data['employee_id'], $data['report_date'], $data['store'], $data['cash_start'],
                    $data['purchase'], $data['purchase_comment'], $data['expense'], $data['expense_comment'],
                    $data['income'], $data['encashment'], $data['revenue'], $data['cashless'], $data['cash_end']
                ]);
                $message = "Отчёт успешно сохранён";
            }
            
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => $message]);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => 'Ошибка при сохранении отчёта: ' . $e->getMessage()]);
        }
        break;
        
    case 'get_all_reports':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $month = $_GET['month'] ?? date('n');
        $year = $_GET['year'] ?? date('Y');
        $store = $_GET['store'] ?? '';
        
        $where = "WHERE MONTH(r.report_date) = ? AND YEAR(r.report_date) = ?";
        $params = [$month, $year];
        
        if ($store) {
            $where .= " AND r.store = ?";
            $params[] = $store;
        }
        
        $stmt = $pdo->prepare("
            SELECT r.*, 
                   CONCAT(e.last_name, ' ', e.first_name) as employee_name
            FROM reportsnew r 
            LEFT JOIN employees e ON e.id = r.employee_id 
            $where 
            ORDER BY r.report_date DESC, r.store, e.last_name
        ");
        $stmt->execute($params);
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Получаем статистику
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as report_count,
                SUM(r.revenue) as total_revenue,
                SUM(r.income) as total_income,
                SUM(r.expense) as total_expense
            FROM reportsnew r 
            $where
        ");
        $stmt->execute($params);
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        
		        // Получаем данные из sales_data для сверки
        $stmtSales = $pdo->prepare("
            SELECT sd.sale_date, sd.store_id, s.name as store_name, 
                   sd.cash_amount, sd.card_amount, sd.total_amount
            FROM sales_data sd
            LEFT JOIN stores s ON s.id = sd.store_id
            WHERE MONTH(sd.sale_date) = ? AND YEAR(sd.sale_date) = ?
        ");
        $stmtSales->execute($params);
        $salesData = $stmtSales->fetchAll(PDO::FETCH_ASSOC);
        
                // Формируем массив для быстрого доступа к данным sales_data по дате и магазину
        $salesDataMap = [];
        foreach ($salesData as $sale) {
            // Используем ID магазина вместо названия, так как в отчетах store хранится как ID
            $key = $sale['sale_date'] . '_' . $sale['store_id'];
            $salesDataMap[$key] = [
                'revenue' => (int)$sale['total_amount'],
                'cashless' => (int)$sale['card_amount']
            ];
        }
        
        // Добавим отладочную информацию в ответ
        $debug_info = [
            'sales_data_count' => count($salesData),
            'sales_data_map_keys' => array_keys($salesDataMap),
            'sample_report_keys' => []
        ];
        
        // Добавим пример ключей из первых 3 отчетов для отладки
        $sample_count = 0;
        foreach ($reports as $report) {
            if ($sample_count < 3) {
                $report_key = $report['report_date'] . '_' . $report['store'];
                $debug_info['sample_report_keys'][] = [
                    'date' => $report['report_date'],
                    'store_id' => $report['store'],
                    'key' => $report_key,
                    'found_in_sales' => isset($salesDataMap[$report_key])
                ];
                $sample_count++;
            }
        }
		
        // Получаем список доступных годов
        $stmt = $pdo->query("SELECT DISTINCT YEAR(report_date) as year FROM reportsnew ORDER BY year DESC");
        $years = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        if (empty($years)) {
            $years = [date('Y')];
        }
        
        $stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
        
                echo json_encode([
            'reports' => $reports,
            'summary' => $summary,
            'years' => $years,
            'stores' => $stores,
            'sales_data' => $salesDataMap,
            'debug' => $debug_info
        ]);
        break;
        
    case 'get_report':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $reportId = $_GET['id'] ?? 0;
			$stmt = $pdo->prepare("
			SELECT r.*, s.name as store_name 
			FROM reportsnew r 
			LEFT JOIN stores s ON s.id = r.store 
			WHERE r.id = ?
		");
        $stmt->execute([$reportId]);
        $report = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => !empty($report),
            'report' => $report
        ]);
        break;
        
    case 'delete_report':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $reportId = $_POST['report_id'] ?? 0;
        
        if (!$reportId) {
            echo json_encode(['error' => 'Не указан ID отчёта']);
            exit;
        }
        
        $stmt = $pdo->prepare("DELETE FROM reportsnew WHERE id = ?");
        $stmt->execute([$reportId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Отчёт удалён'
        ]);
        break;
        
	case 'edit_report_admin':
		$user = getCurrentUser($pdo);
		if (!$user || !checkAccess($user, 'manager')) {
			echo json_encode(['error' => 'Доступ запрещён']);
			exit;
		}
		
		$reportId = $_POST['report_id'] ?? 0;
		$employeeId = $_POST['employee_id'] ?? 0;
		$storeName = $_POST['store'] ?? '';
		// Получаем ID магазина по имени
		$stmt = $pdo->prepare("SELECT id FROM stores WHERE name = ? AND is_active = 1");
		$stmt->execute([$storeName]);
		$storeData = $stmt->fetch(PDO::FETCH_ASSOC);
		$store = $storeData ? $storeData['id'] : 0;
		$reportDate = $_POST['report_date'] ?? date('Y-m-d');
		
		// Добавляем новые поля для редактирования
		$cashStart = (int)($_POST['cash_start'] ?? 0);
		$cashEnd = (int)($_POST['cash_end'] ?? 0);
		$purchase = (int)($_POST['purchase'] ?? 0);
		$purchaseComment = $_POST['purchase_comment'] ?? '';
		$expense = (int)($_POST['expense'] ?? 0);
		$expenseComment = $_POST['expense_comment'] ?? '';
		$income = (int)($_POST['income'] ?? 0);
		$encashment = (int)($_POST['encashment'] ?? 0);
		$revenue = (int)($_POST['revenue'] ?? 0);
		$cashless = (int)($_POST['cashless'] ?? 0);
		$co2Full = (int)($_POST['co2_full'] ?? 0);
		$co2Empty = (int)($_POST['co2_empty'] ?? 0);
		$nitrogenFull = (int)($_POST['nitrogen_full'] ?? 0);
		$nitrogenEmpty = (int)($_POST['nitrogen_empty'] ?? 0);
		
		if (!$reportId || !$employeeId || !$store || !$reportDate) {
			echo json_encode(['error' => 'Основные поля обязательны для заполнения']);
			exit;
		}
		
		try {
			$pdo->beginTransaction();
			
			// Получаем старые значения
			$stmt = $pdo->prepare("SELECT * FROM reportsnew WHERE id = ?");
			$stmt->execute([$reportId]);
			$oldReport = $stmt->fetch(PDO::FETCH_ASSOC);
			
			if (!$oldReport) {
				throw new Exception("Отчёт не найден");
			}
			
			// Обновляем отчёт со всеми полями
			$stmt = $pdo->prepare("
				UPDATE reportsnew 
				SET employee_id = ?, store = ?, report_date = ?, 
					cash_start = ?, cash_end = ?, purchase = ?, purchase_comment = ?, 
					expense = ?, expense_comment = ?, income = ?, encashment = ?, 
					revenue = ?, cashless = ?, co2_full = ?, co2_empty = ?, nitrogen_full = ?, nitrogen_empty = ?, updated_at = NOW()
				WHERE id = ?
			");
			$stmt->execute([
				$employeeId, $store, $reportDate,
				$cashStart, $cashEnd, $purchase, $purchaseComment,
				$expense, $expenseComment, $income, $encashment,
				$revenue, $cashless, $co2Full, $co2Empty, $nitrogenFull, $nitrogenEmpty, $reportId
			]);
			
			// Записываем изменения в историю
			$changes = [];
			$fields = [
				'purchase', 'purchase_comment', 'expense', 'expense_comment',
				'income', 'encashment', 'revenue', 'cashless', 'co2_full', 'co2_empty', 'nitrogen_full', 'nitrogen_empty'
			];
			
			foreach ($fields as $field) {
				if (isset($oldReport[$field]) && 
					$oldReport[$field] != ${str_replace('_comment', 'Comment', str_replace('_', '', lcfirst(ucwords($field, '_'))))}) {
					$newValue = ${str_replace('_comment', 'Comment', str_replace('_', '', lcfirst(ucwords($field, '_'))))};
					$changes[] = [$field, $oldReport[$field], $newValue];
				}
			}
			
			foreach ($changes as $change) {
				$stmt = $pdo->prepare("
					INSERT INTO report_history (report_id, changed_by, field_name, old_value, new_value)
					VALUES (?, ?, ?, ?, ?)
				");
				$stmt->execute([$reportId, $user['id'], $change[0], $change[1], $change[2]]);
			}
			
			$pdo->commit();
			echo json_encode([
				'success' => true,
				'message' => 'Отчёт обновлён'
			]);
			
		} catch (Exception $e) {
			$pdo->rollBack();
			echo json_encode(['error' => 'Ошибка при обновлении отчёта: ' . $e->getMessage()]);
		}
		break;
			
		case 'get_dashboard_data':
			$user = getCurrentUser($pdo);
			if (!$user) {
				echo json_encode(['error' => 'Не авторизован']);
				exit;
			}
			
			// Получаем параметры месяца и года
			$month = $_GET['month'] ?? date('n');
			$year = $_GET['year'] ?? date('Y');
			
			// Если пользователь - руководитель (manager, deputy, admin), загружаем таблицу отчётов
			if (checkAccess($user, 'manager')) {
				// Получаем данные за текущий месяц
				$currentMonth = (int)$month;
				$currentYear = (int)$year;
				
				$where = "WHERE MONTH(r.report_date) = ? AND YEAR(r.report_date) = ?";
				$params = [$currentMonth, $currentYear];
				/*
				// Начало периода: 1-е число прошлого месяца
				$startDate = date('Y-m-01', strtotime('-2 month'));
				// Конец периода: сегодня
				$endDate = date('Y-m-d');

				// Изменяем WHERE условие, чтобы включить данные с прошлого месяца по сегодня
				$where = "WHERE r.report_date >= ? AND r.report_date <= ?";
				$params = [$startDate, $endDate];
				*/
				
				// Получаем ВСЕ отчёты за текущий месяц со всеми полями
				$stmt = $pdo->prepare("
					SELECT r.*, 
						   CONCAT(e.last_name, ' ', e.first_name) as employee_name,
						   s.name as store_name,
						   e.store as employee_store
					FROM reportsnew r 
					LEFT JOIN employees e ON e.id = r.employee_id 
					LEFT JOIN stores s ON s.id = r.store  -- Добавлен JOIN с stores
					$where 
					ORDER BY r.report_date DESC, r.store, e.last_name
				");
				$stmt->execute($params);
				$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
				
				// Количество активных магазинов (кроме офиса)
				$storeCountStmt = $pdo->query("SELECT COUNT(*) as cnt FROM stores WHERE is_active = 1 AND name != 'Офис'");
				$storeCount = $storeCountStmt->fetch(PDO::FETCH_ASSOC)['cnt'] ?? 0;
				
				// Получаем статистику за месяц
				$stmt = $pdo->prepare("
					SELECT 
						COUNT(*) as report_count,
						SUM(r.revenue) as total_revenue,
						SUM(r.income) as total_income,
						SUM(r.expense) as total_expense,
						SUM(r.cash_start) as total_cash_start,
						SUM(r.cash_end) as total_cash_end,
						SUM(r.purchase) as total_purchase,
						SUM(r.encashment) as total_encashment,
						SUM(r.cashless) as total_cashless
					FROM reportsnew r 
					$where
				");
				$stmt->execute($params);
				$summary = $stmt->fetch(PDO::FETCH_ASSOC);
				
				// Получаем статистику по сотрудникам
				$stmt = $pdo->query("SELECT COUNT(*) as total FROM employees WHERE is_active = TRUE");
				$totalEmployees = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
				
				$stmt = $pdo->query("SELECT COUNT(*) as active FROM employees WHERE is_active = TRUE");
				$activeEmployees = $stmt->fetch(PDO::FETCH_ASSOC)['active'];
				
				// Получаем данные по последней выручке для каждого магазина
$today = date('Y-m-d');
$stmt = $pdo->query("SELECT id, name FROM stores WHERE is_active = 1 AND name != 'Офис'");
$storesData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Создаем маппинг id->name и массив названий
$storeMapping = [];
$stores = [];

foreach ($storesData as $store) {
    $storeMapping[$store['id']] = $store['name'];
    $stores[] = $store['name'];
}

// Получаем последнюю выручку для каждого магазина
$lastRevenue = [];
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));

foreach ($storeMapping as $storeId => $storeName) {
    // Сначала проверяем есть ли выручка за сегодня
    $stmt = $pdo->prepare("SELECT SUM(revenue) as revenue FROM reportsnew WHERE store = ? AND report_date = ?");
    $stmt->execute([$storeId, $today]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result['revenue'] && (int)$result['revenue'] > 0) {
        // Если есть выручка за сегодня, используем её
        $lastRevenue[$storeName] = (int)$result['revenue'];
    } else {
        // Если нет выручки за сегодня, берем вчерашнюю
        $stmt = $pdo->prepare("SELECT SUM(revenue) as revenue FROM reportsnew WHERE store = ? AND report_date = ?");
        $stmt->execute([$storeId, $yesterday]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $lastRevenue[$storeName] = $result['revenue'] ? (int)$result['revenue'] : 0;
    }
}
				
				// Формируем ответ для руководителей
				echo json_encode([
					'success' => true,
					'is_manager' => true,
					'data' => [
						'reports' => $reports,
						'summary' => $summary,
						'total_employees' => $totalEmployees,
						'active_employees' => $activeEmployees,
						'current_month' => $currentMonth,
						'current_year' => $currentYear,
						'stores' => $stores,
						'yesterday_revenue' => $lastRevenue,
						'store_count' => $storeCount,
						'month_name' => [
							1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
							5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август',
							9 => 'Сентябрь', 10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
						][$currentMonth]
					]
				]);
			} else {
    // Новый код для обычных продавцов (employee) с данными из таблицы
    $currentMonth = date('n');
    $currentYear = date('Y');
    $userId = $user['id'];
    
    // Получаем правила опозданий
    $rulesStmt = $pdo->query("SELECT late_rule_time, bonus_rule_time FROM late_rules WHERE id = 1 LIMIT 1");
    $work_date_rules = $rulesStmt->fetch(PDO::FETCH_ASSOC);
    $lateStartTime = strtotime($work_date_rules['late_rule_time']);
    
    // --- НОВАЯ ЛОГИКА: Проверка опозданий за прошлый месяц для увеличения штрафа ---
    $prevMonth = $currentMonth - 1;
    $prevYear = $currentYear;
    if ($prevMonth < 1) {
        $prevMonth = 12;
        $prevYear = $currentYear - 1;
    }
    
    $stmtPrev = $pdo->prepare("
        SELECT COUNT(*) as late_count
        FROM late_records
        WHERE employee_id = ?
          AND YEAR(work_date) = ?
          AND MONTH(work_date) = ?
          AND is_excused = 0
          AND arrival_time > ? 
    ");
    $stmtPrev->execute([$userId, $prevYear, $prevMonth, $work_date_rules['late_rule_time']]);
    $prevMonthLateCount = (int)$stmtPrev->fetchColumn();
    
    $multiplier = 1;
	if ($prevMonthLateCount >= 3) {
		// Проверяем, был ли в прошлом месяце уже двойной штраф
		$prevPrevMonth = $prevMonth - 1;
		$prevPrevYear = $prevYear;
		if ($prevPrevMonth < 1) {
			$prevPrevMonth = 12;
			$prevPrevYear = $prevYear - 1;
		}
		
		$stmtPrevPrev = $pdo->prepare("
			SELECT COUNT(*) as late_count
			FROM late_records
			WHERE employee_id = ?
			  AND YEAR(work_date) = ?
			  AND MONTH(work_date) = ?
			  AND is_excused = 0
			  AND arrival_time > ? 
		");
		$stmtPrevPrev->execute([$userId, $prevPrevYear, $prevPrevMonth, $work_date_rules['late_rule_time']]);
		$prevPrevMonthLateCount = (int)$stmtPrevPrev->fetchColumn();
		
		if ($prevPrevMonthLateCount >= 3) {
			$multiplier = 4;
		} else {
			$multiplier = 2;
		}
	}
    // --- КОНЕЦ НОВОЙ ЛОГИКИ ---
    
    // Получаем ВСЕ записи о приходах за месяц (без учёта уважительных причин)
    $stmt = $pdo->prepare("
        SELECT * 
        FROM late_records 
        WHERE employee_id = ? 
          AND YEAR(work_date) = ? 
          AND MONTH(work_date) = ? 
          AND is_excused = 0
    ");
    $stmt->execute([$userId, $currentYear, $currentMonth]);
    $allLateRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Переменные для подсчёта статистики (оставляем для совместимости)
    $lateCount_pol = 0;       // количество опозданий после 10:00
    $lateCount_bonus = 0;     // количество приходов после 9:45 (для совместимости, можно не использовать)
    $totalFine = 0;           // сумма штрафа (оставляем для отображения)
    
    // Базовая премия 0
    $bonusPercentage = 0;
    
    // Фиксированные временные метки для категорий (используем значения из правил как основу, но приводим к нужным)
    $time_945 = strtotime('09:45:00');
    $time_1000 = strtotime('10:00:00');
    
    foreach ($allLateRecords as $record) {
        $arrivalTime = strtotime($record['arrival_time']);
        
        // Определяем категорию
        if ($arrivalTime < $time_945) {
			// До 9:45 -> +7%
			$bonusPercentage += 7;
		} elseif ($arrivalTime >= $time_945 && $arrivalTime < $time_1000) {
			// С 9:45 до 9:59 -> 0% (не влияет)
			// Ничего не делаем, процент не меняется
		} else {
			// После 10:00 -> -20%
			$bonusPercentage -= 20;
			$lateCount_pol++; // увеличиваем счётчик опозданий после 10:00
		}
    // Ограничиваем процент от 0 до 100 (не может быть отрицательным или больше 100)
    $bonusPercentage = max(0, min(150, $bonusPercentage));
        
                // Расчёт штрафа
        if ($arrivalTime > $lateStartTime) {
            $secondsLate = $arrivalTime - $lateStartTime;
            $minutesLate = floor($secondsLate / 60);
            $fineForRecord = ceil($minutesLate / 10) * 100;
            $totalFine += ($fineForRecord * $multiplier);
        }
    }
    
    
    // Для совместимости оставляем $lateCount_bonus = количество приходов после bonus_rule_time
    $bonusStmt = $pdo->prepare("
        SELECT * 
        FROM late_records 
        WHERE employee_id = ? 
          AND YEAR(work_date) = ? 
          AND MONTH(work_date) = ? 
          AND arrival_time > ?
          AND is_excused = 0
    ");
    $bonusStmt->execute([
        $userId, 
        $currentYear, 
        $currentMonth, 
        $work_date_rules['bonus_rule_time']
    ]);
    $bonusRecords = $bonusStmt->fetchAll(PDO::FETCH_ASSOC);
    $lateCount_bonus = count($bonusRecords);
	
	// Пользовательский код статистики продавца (выручка Текущий месяц)
    $stmt = $pdo->prepare("
        SELECT SUM(revenue) as total_revenue 
        FROM reportsnew 
        WHERE employee_id = ? 
          AND YEAR(report_date) = ? 
          AND MONTH(report_date) = ? 
    ");
    $stmt->execute([
        $userId, 
        $currentYear, 
        $currentMonth
    ]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);
	$monthly_sales_pol = $result['total_revenue'];
	
	// Пользовательский код статистики продавца (выручка Прошлый месяц)
    $start = new DateTime('first day of last month');
	$end   = new DateTime('last day of last month');
	
	$stmt = $pdo->prepare("
        SELECT SUM(revenue) as total_revenue_last 
        FROM reportsnew 
        WHERE employee_id = ? 
          AND report_date BETWEEN ? AND ?
    ");
    $stmt->execute([
        $userId, 
        $start->format('Y-m-d'),
		$end->format('Y-m-d')
    ]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);
	$monthly_sales_pol_last = $result['total_revenue_last'];
	
	// Проверяем, есть ли данные в таблице employee_dashboard_data
    $stmt = $pdo->prepare("
        SELECT * FROM employee_dashboard_data 
        WHERE employee_id = ? AND month = ? AND year = ?
    ");
    $stmt->execute([$userId, $currentMonth, $currentYear]);
    $dashboardData = $stmt->fetch(PDO::FETCH_ASSOC);
    	
    if ($dashboardData) {
        // Данные есть в таблице, используем их
        $lateCount = (int)$lateCount_pol;
        $monthlySales = (float)$monthly_sales_pol;
		$totalFine = (int)$totalFine;
        $salesTarget = (float)$dashboardData['sales_target'];
        $rating = (float)$dashboardData['rating'];
        $reportsCount = (int)$dashboardData['reports_count'];
        $totalWorkingDays = (int)$dashboardData['total_working_days'];
        $lastMonthSales = (float)$monthly_sales_pol_last;
        $totalEmployees = (int)$dashboardData['total_employees'];
        $userRank = (int)$dashboardData['user_rank'];
        
        // Статус опозданий
        $lateStatus = $lateCount == 0 ? '✅ Отлично!' : ($lateCount == 1 ? '⚠️⚠️⚠️' : ($lateCount == 2 ? '⚠️ Еще одно опоздание → двойной штраф в следующем месяце' : 'В следующем месяце штраф х2!'));
        
        // Сообщение о бонусе
        $bonusMessage = "";//$bonusPercentage >= 75 ? '🎉 Отличный результат!' : ($bonusPercentage >= 50 ? '👍 Премия утекает!' : ($bonusPercentage >= 25 ? '📈 Старайся до 9:45!' : '📈 Старайся до 9:45!')); //'⚠️ Следующий месяц штраф х2!'
        
        // Сообщение о рейтинге
        $ratingMessage = $rating >= 4.5 ? '⭐ Лучший продавец!' : ($rating >= 4.0 ? '👍 Хороший результат' : '📊 Средний показатель');
        
        // Изменение продаж
        $salesChange = $lastMonthSales > 0 ? round((($monthlySales - $lastMonthSales) / $lastMonthSales) * 100, 1) : ($monthlySales > 0 ? 100 : 0);
        
        // Процент рабочих дней
        $workDaysPercentage = $totalWorkingDays > 0 ? round(($reportsCount / $totalWorkingDays) * 100, 1) : 0;
        
					} else {
						// Данных нет в таблице, используем старую логику как fallback
						// 1. Опоздания в этом месяце
						$lateCount = (int)$lateCount_pol;
						$monthlySales = (float)$monthly_sales_pol;
						$totalFine = (int)$totalFine;
						
						// 2. Продажи за месяц
						$stmt = $pdo->prepare("
							SELECT COALESCE(SUM(revenue), 0) as monthly_sales 
							FROM reportsnew 
							WHERE employee_id = ? 
							AND MONTH(report_date) = ? 
							AND YEAR(report_date) = ?
						");
						$stmt->execute([$userId, $currentMonth, $currentYear]);
						$salesData = $stmt->fetch(PDO::FETCH_ASSOC);
						$monthlySales = $salesData['monthly_sales'] ?: 0;
						
						// 3. Цель продаж на месяц
						$salesTarget = 1000000;
						$salesPercentage = $salesTarget > 0 ? round(($monthlySales / $salesTarget) * 100, 1) : 0;
						
						// 5. Рейтинг в компании
						$rating = 4.0; // Средний рейтинг по умолчанию
						
						// 6. Прогресс за прошлый месяц
						$lastMonth = $currentMonth - 1;
						$lastMonthYear = $currentYear;
						if ($lastMonth < 1) {
							$lastMonth = 12;
							$lastMonthYear = $currentYear - 1;
						}
						
						$stmt = $pdo->prepare("
							SELECT COALESCE(SUM(revenue), 0) as last_month_sales 
							FROM reportsnew 
							WHERE employee_id = ? 
							AND MONTH(report_date) = ? 
							AND YEAR(report_date) = ?
						");
						$stmt->execute([$userId, $lastMonth, $lastMonthYear]);
						$lastMonthData = $stmt->fetch(PDO::FETCH_ASSOC);
						$lastMonthSales = $lastMonthData['last_month_sales'] ?: 0;
						
						// 7. Количество отчётов в этом месяце
						$stmt = $pdo->prepare("
							SELECT COUNT(*) as reports_count 
							FROM reportsnew 
							WHERE employee_id = ? 
							AND MONTH(report_date) = ? 
							AND YEAR(report_date) = ?
						");
						$stmt->execute([$userId, $currentMonth, $currentYear]);
						$reportsData = $stmt->fetch(PDO::FETCH_ASSOC);
						$reportsCount = $reportsData['reports_count'] ?: 0;
						
						// 8. Рабочие дни в месяце
						$totalWorkingDays = date('t');
						$workDaysPercentage = $totalWorkingDays > 0 ? round(($reportsCount / $totalWorkingDays) * 100, 1) : 0;
						
						// 9. Общее количество сотрудников
						$stmt = $pdo->query("SELECT COUNT(*) as total FROM employees WHERE is_active = TRUE AND role = 'employee'");
						$totalEmployeesData = $stmt->fetch(PDO::FETCH_ASSOC);
						$totalEmployees = $totalEmployeesData['total'] ?: 0;
						
						// 10. Рейтинг сотрудника (рассчитываем по продажам)
						$userRank = 1; // По умолчанию 1
						
						// Статус опозданий
        $lateStatus = $lateCount == 0 ? '✅ Отлично!' : ($lateCount == 1 ? '⚠️⚠️⚠️' : ($lateCount == 2 ? '⚠️ Еще одно опоздание → двойной штраф в следующем месяце' : 'В следующем месяце штраф х2!'));
        
        $bonusMessage = "";//$bonusPercentage >= 75 ? '🎉 Отличный результат!' : ($bonusPercentage >= 50 ? '👍 Премия утекает!' : ($bonusPercentage >= 25 ? '📈 Старайся до 9:45!' : '📈 Старайся до 9:45!')); //'⚠️ Следующий месяц штраф х2!'
        
        // Сообщение о рейтинге
        $ratingMessage = $rating >= 4.5 ? '⭐ Лучший продавец!' : ($rating >= 4.0 ? '👍 Хороший результат' : '📊 Средний показатель');
        
        // Изменение продаж
        $salesChange = $lastMonthSales > 0 ? round((($monthlySales - $lastMonthSales) / $lastMonthSales) * 100, 1) : ($monthlySales > 0 ? 100 : 0);
        
        // Процент рабочих дней
        $workDaysPercentage = $totalWorkingDays > 0 ? round(($reportsCount / $totalWorkingDays) * 100, 1) : 0;
					}
					
								// Получаем максимальную выручку за месяц среди всех активных продавцов
				$maxRevenueStmt = $pdo->prepare("
					SELECT MAX(total) as max_revenue FROM (
						SELECT SUM(r.revenue) as total
						FROM reportsnew r
						JOIN employees e ON e.id = r.employee_id
						WHERE YEAR(r.report_date) = ? AND MONTH(r.report_date) = ?
						  AND e.is_active = TRUE
						GROUP BY r.employee_id
					) as sub
				");
				$maxRevenueStmt->execute([$currentYear, $currentMonth]);
				$maxRevenueData = $maxRevenueStmt->fetch(PDO::FETCH_ASSOC);
				$maxRevenue = $maxRevenueData['max_revenue'] ?? 0;
				
				// ПОЛУЧАЕМ РЕЙТИНГ ТЕКУЩЕГО СОТРУДНИКА
				$rankStmt = $pdo->prepare("
					SELECT employee_id, SUM(revenue) as total
					FROM reportsnew
					WHERE YEAR(report_date) = ? AND MONTH(report_date) = ?
					GROUP BY employee_id
					ORDER BY total DESC
				");
				$rankStmt->execute([$currentYear, $currentMonth]);
				$rankings = $rankStmt->fetchAll(PDO::FETCH_ASSOC);
				
				$userRank = 0;
				foreach ($rankings as $index => $row) {
					if ($row['employee_id'] == $user['id']) {
						$userRank = $index + 1;
						break;
					}
				}
				
				// Если сотрудник не найден в рейтинге (нет отчётов), ставим последнее место
				if ($userRank == 0) {
					$userRank = count($rankings) + 1;
				}
				
									echo json_encode([
						'success' => true,
						'is_manager' => false,
						'data' => [
							'late_count' => $lateCount,
							'late_status' => $lateStatus,
							'total_fine' => $totalFine,
							'monthly_sales' => $monthlySales,
							'sales_target' => $salesTarget,
							'sales_percentage' => $salesPercentage,
							'bonus_percentage' => $bonusPercentage,
							'bonus_message' => $bonusMessage,
							'rating' => $rating,
							'rating_message' => $ratingMessage,
							'total_employees' => $totalEmployees,
							'user_rank' => $userRank,
							'max_revenue' => $maxRevenue, // Добавленная строка
							'last_month_sales' => $lastMonthSales,
							'sales_change' => $salesChange,
							'reports_count' => $reportsCount,
							'total_working_days' => $totalWorkingDays,
							'work_days_percentage' => $workDaysPercentage,
							'current_month' => $currentMonth,
							'current_year' => $currentYear,
							'month_name' => [
								1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
								5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август',
								9 => 'Сентябрь', 10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
							][$currentMonth]
						]
					]);
				}
				break;
		case 'get_late_records':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$month = $_GET['month'] ?? date('n');
			$year = $_GET['year'] ?? date('Y');
			$store = $_GET['store'] ?? '';
			$employee_id = $_GET['employee_id'] ?? '';
			
			$where = "WHERE MONTH(l.work_date) = ? AND YEAR(l.work_date) = ?";
			$params = [$month, $year];
			
			if ($store) {
				$where .= " AND l.store = ?";
				$params[] = $store;
			}
			
			if ($employee_id) {
				$where .= " AND l.employee_id = ?";
				$params[] = $employee_id;
			}
			
			$stmt = $pdo->prepare("
				SELECT l.*, 
					   CONCAT(e.last_name, ' ', e.first_name) as employee_name,
					   l.store,
					   ce.first_name as created_first_name,
					   ce.last_name as created_last_name
				FROM late_records l
				LEFT JOIN employees e ON e.id = l.employee_id
				LEFT JOIN employees ce ON ce.id = l.created_by
				$where
				ORDER BY l.work_date DESC, l.store, e.last_name
			");
			$stmt->execute($params);
			$records = $stmt->fetchAll(PDO::FETCH_ASSOC);
			
			// Получаем список сотрудников для фильтра
			$stmt = $pdo->query("SELECT id, last_name, first_name FROM employees WHERE is_active = TRUE ORDER BY last_name");
			$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
			
			$stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
			
			echo json_encode([
				'records' => $records,
				'employees' => $employees,
				'stores' => $stores
			]);
			break;

		case 'add_late_record':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$employee_id = $_POST['employee_id'] ?? '';
			$store = $_POST['store'] ?? '';
			$work_date = $_POST['work_date'] ?? '';
			$arrival_time = $_POST['arrival_time'] ?? '';
			$departure_time = $_POST['departure_time'] ?? '';
			$late_reason = $_POST['late_reason'] ?? '';
			$is_excused = $_POST['is_excused'] ?? 0;
			
			if (empty($employee_id) || empty($store) || empty($work_date) || empty($arrival_time)) {
				echo json_encode(['error' => 'Обязательные поля не заполнены']);
				exit;
			}
			
			// Получаем правила опозданий для этого магазина
			$stmt = $pdo->prepare("SELECT * FROM late_rules WHERE store = ? OR store = 'all' ORDER BY id DESC LIMIT 1");
			$stmt->execute([$store]);
			$rule = $stmt->fetch(PDO::FETCH_ASSOC);

			$late_rule_time = $rule ? $rule['late_rule_time'] : '09:00:00';
			$bonus_rule_time = $rule ? $rule['bonus_rule_time'] : '09:00:00';

			$arrival_datetime = strtotime($work_date . ' ' . $arrival_time);
			$late_rule_datetime = strtotime($work_date . ' ' . $late_rule_time);
			$late_minutes = max(0, floor(($arrival_datetime - $late_rule_datetime) / 60));
			
			try {
			// Проверяем, есть ли уже запись за этот день
			$stmt = $pdo->prepare("SELECT id FROM late_records WHERE employee_id = ? AND work_date = ?");
			$stmt->execute([$employee_id, $work_date]);
			
			if ($stmt->fetch()) {
				echo json_encode(['error' => 'Запись за этот день уже существует']);
				exit;
			}
			
			$stmt = $pdo->prepare("
				INSERT INTO late_records 
				(employee_id, store, work_date, arrival_time, departure_time, 
				 late_reason, is_excused, created_by)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?)
			");
			$stmt->execute([
				$employee_id, $store, $work_date, $arrival_time, $departure_time,
				$late_reason, $is_excused, $user['id']
			]);
			
			echo json_encode([
				'success' => true,
				'message' => 'Запись об опоздании добавлена',
				'record_id' => $pdo->lastInsertId()
			]);
			
		} catch (Exception $e) {
			echo json_encode(['error' => 'Ошибка при добавлении записи: ' . $e->getMessage()]);
		}
			break;

		case 'delete_late_record':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$record_id = $_POST['record_id'] ?? 0;
			
			if (!$record_id) {
				echo json_encode(['error' => 'Не указан ID записи']);
				exit;
			}
			
			$stmt = $pdo->prepare("DELETE FROM late_records WHERE id = ?");
			$stmt->execute([$record_id]);
			
			echo json_encode([
				'success' => true,
				'message' => 'Запись удалена'
			]);
			break;
		
		case 'get_late_rules':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$stmt = $pdo->query("SELECT * FROM late_rules ORDER BY store = 'all' DESC, store ASC");
			$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
			
			$stores = ['all' => 'Все магазины', 'Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
			
			echo json_encode([
				'success' => true,
				'rules' => $rules,
				'stores' => $stores
			]);
			break;

		case 'save_late_rule':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$store = $_POST['store'] ?? '';
			$late_rule_time = $_POST['late_rule_time'] ?? '09:00:00';
			$bonus_rule_time = $_POST['bonus_rule_time'] ?? '09:00:00';
			
			if (empty($store)) {
				echo json_encode(['error' => 'Магазин обязателен для заполнения']);
				exit;
			}
			
			try {
				// Проверяем, есть ли уже правило для этого магазина
				$stmt = $pdo->prepare("SELECT id FROM late_rules WHERE store = ?");
				$stmt->execute([$store]);
				
				if ($stmt->fetch()) {
					// Обновляем существующее правило
					$stmt = $pdo->prepare("
						UPDATE late_rules 
						SET late_rule_time = ?, bonus_rule_time = ?, updated_at = NOW()
						WHERE store = ?
					");
					$stmt->execute([$late_rule_time, $bonus_rule_time, $store]);
					$message = "Правило обновлено";
				} else {
					// Создаем новое правило
					$stmt = $pdo->prepare("
						INSERT INTO late_rules (store, late_rule_time, bonus_rule_time)
						VALUES (?, ?, ?)
					");
					$stmt->execute([$store, $late_rule_time, $bonus_rule_time]);
					$message = "Правило добавлено";
				}
				
				echo json_encode([
					'success' => true,
					'message' => $message
				]);
				
			} catch (Exception $e) {
				echo json_encode(['error' => 'Ошибка при сохранении правила: ' . $e->getMessage()]);
			}
			break;

		case 'delete_late_rule':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$rule_id = $_POST['rule_id'] ?? 0;
			
			if (!$rule_id) {
				echo json_encode(['error' => 'Не указан ID правила']);
				exit;
			}
			
			$stmt = $pdo->prepare("DELETE FROM late_rules WHERE id = ? AND store != 'all'");
			$stmt->execute([$rule_id]);
			
			echo json_encode([
				'success' => true,
				'message' => 'Правило удалено'
			]);
			break;
		    case 'edit_late_record':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $record_id = $_POST['record_id'] ?? 0;
        $employee_id = $_POST['employee_id'] ?? '';
        $store = $_POST['store'] ?? '';
        $work_date = $_POST['work_date'] ?? '';
        $arrival_time = $_POST['arrival_time'] ?? '';
        $departure_time = $_POST['departure_time'] ?? '';
        $late_reason = $_POST['late_reason'] ?? '';
        $is_excused = $_POST['is_excused'] ?? 0;
        
        if (empty($record_id) || empty($employee_id) || empty($store) || empty($work_date) || empty($arrival_time)) {
            echo json_encode(['error' => 'Обязательные поля не заполнены']);
            exit;
        }
        
        try {
            // Обновляем запись об опоздании
            $stmt = $pdo->prepare("
                UPDATE late_records 
                SET employee_id = ?, store = ?, work_date = ?, arrival_time = ?, 
                    departure_time = ?, late_reason = ?, is_excused = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $employee_id, $store, $work_date, $arrival_time,
                $departure_time, $late_reason, $is_excused, $record_id
            ]);
            
            echo json_encode([
                'success' => true,
                'message' => 'Запись об опоздании обновлена'
            ]);
            
        } catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка при обновлении записи: ' . $e->getMessage()]);
        }
        break;
        
    case 'get_late_record':
        $user = getCurrentUser($pdo);
        if (!$user || !checkAccess($user, 'manager')) {
            echo json_encode(['error' => 'Доступ запрещён']);
            exit;
        }
        
        $record_id = $_GET['record_id'] ?? 0;
        
        if (!$record_id) {
            echo json_encode(['error' => 'Не указан ID записи']);
            exit;
        }
        
        $stmt = $pdo->prepare("
            SELECT l.*, 
                   CONCAT(e.last_name, ' ', e.first_name) as employee_name
            FROM late_records l
            LEFT JOIN employees e ON e.id = l.employee_id
            WHERE l.id = ?
        ");
        $stmt->execute([$record_id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => !empty($record),
            'record' => $record
        ]);
        break;
		
		case 'get_bonus_details':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    
    $employeeId = isset($_GET['employee_id']) ? (int)$_GET['employee_id'] : $user['id'];
    $month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
    $year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
    
    // Проверка доступа: если запрашивает не себя, то нужны права manager
    if ($employeeId != $user['id'] && !checkAccess($user, 'manager')) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    // Получаем правила опозданий
    $rulesStmt = $pdo->query("SELECT late_rule_time, bonus_rule_time FROM late_rules WHERE id = 1 LIMIT 1");
    $work_date_rules = $rulesStmt->fetch(PDO::FETCH_ASSOC);
    
    // Получаем все записи за месяц
    $stmt = $pdo->prepare("
        SELECT l.*, 
               CONCAT(e.last_name, ' ', e.first_name) as employee_name
        FROM late_records l
        LEFT JOIN employees e ON e.id = l.employee_id
        WHERE l.employee_id = ? AND YEAR(l.work_date) = ? AND MONTH(l.work_date) = ?
        ORDER BY l.work_date
    ");
    $stmt->execute([$employeeId, $year, $month]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $time_945 = strtotime('09:45:00');
    $time_1000 = strtotime('10:00:00');
    $lateStartTime = strtotime($work_date_rules['late_rule_time']);
    
    $details = [];
    $running_percent = 0;
	// Получаем правила опозданий
	$rulesStmt = $pdo->query("SELECT late_rule_time, bonus_rule_time FROM late_rules WHERE id = 1 LIMIT 1");
	$work_date_rules = $rulesStmt->fetch(PDO::FETCH_ASSOC);
	$lateStartTime = strtotime($work_date_rules['late_rule_time']);

	// --- НОВАЯ ЛОГИКА: Проверка опозданий за прошлый месяц для увеличения штрафа ---
	$prevMonth = $month - 1;
	$prevYear = $year;
	if ($prevMonth < 1) {
		$prevMonth = 12;
		$prevYear = $year - 1;
	}

	$stmtPrev = $pdo->prepare("
		SELECT COUNT(*) as late_count
		FROM late_records
		WHERE employee_id = ?
		  AND YEAR(work_date) = ?
		  AND MONTH(work_date) = ?
		  AND is_excused = 0
		  AND arrival_time > ? 
	");
	$stmtPrev->execute([$employeeId, $prevYear, $prevMonth, $work_date_rules['late_rule_time']]);
	$prevMonthLateCount = (int)$stmtPrev->fetchColumn();

	$multiplier = 1;
	if ($prevMonthLateCount >= 3) {
		// Проверяем, был ли в прошлом месяце уже двойной штраф
		$prevPrevMonth = $prevMonth - 1;
		$prevPrevYear = $prevYear;
		if ($prevPrevMonth < 1) {
			$prevPrevMonth = 12;
			$prevPrevYear = $prevYear - 1;
		}
		
		$stmtPrevPrev = $pdo->prepare("
			SELECT COUNT(*) as late_count
			FROM late_records
			WHERE employee_id = ?
			  AND YEAR(work_date) = ?
			  AND MONTH(work_date) = ?
			  AND is_excused = 0
			  AND arrival_time > ? 
		");
		$stmtPrevPrev->execute([$employeeId, $prevPrevYear, $prevPrevMonth, $work_date_rules['late_rule_time']]);
		$prevPrevMonthLateCount = (int)$stmtPrevPrev->fetchColumn();
		
		if ($prevPrevMonthLateCount >= 3) {
			$multiplier = 4;
		} else {
			$multiplier = 2;
		}
	}
	// --- КОНЕЦ НОВОЙ ЛОГИКИ ---
    foreach ($records as $record) {
        $arrivalTime = strtotime($record['arrival_time']);
        $date = $record['work_date'];
        
        if ($record['is_excused']) {
            $category = 'Уважительная причина (не учитывается)';
            $change = 0;
        } else {
            if ($arrivalTime < $time_945) {
                $category = 'До 9:45';
                $change = 7;
            } elseif ($arrivalTime >= $time_945 && $arrivalTime < $time_1000) {
                $category = '9:45 - 9:59';
                $change = 0;
            } else {
                $category = 'После 10:00';
                $change = -20;
            }
            $running_percent += $change;
            $running_percent = max(0, min(150, $running_percent));
        }
        
        $fine = 0;
		if (!$record['is_excused'] && $arrivalTime > $lateStartTime) {
			$secondsLate = $arrivalTime - $lateStartTime;
			$minutesLate = floor($secondsLate / 60);
			$fine = ceil($minutesLate / 10) * 100;
			$fine = $fine * $multiplier;
		}
        
        $details[] = [
            'date' => $date,
            'arrival_time' => $record['arrival_time'],
            'departure_time' => $record['departure_time'],
            'category' => $category,
            'change' => $change,
            'running_percent' => $running_percent,
            'fine' => $fine,
            'is_excused' => (bool)$record['is_excused'],
            'late_reason' => $record['late_reason']
        ];
    }
    
    $final_percent = $running_percent;
    
    echo json_encode([
		'success' => true,
		'employee_name' => $records[0]['employee_name'] ?? 'Неизвестно',
		'month' => $month,
		'year' => $year,
		'details' => $details,
		'final_percent' => $final_percent,
		'multiplier' => $multiplier,
		'prev_month_late_count' => $prevMonthLateCount
	]);
    break;
	
		    case 'get_employee_stats':
			$user = getCurrentUser($pdo);
			if (!$user || !checkAccess($user, 'manager')) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$employeeId = $_GET['employee_id'] ?? 0;
			
			if (!$employeeId) {
				echo json_encode(['error' => 'Не указан ID сотрудника']);
				exit;
			}
			
			try {
				// Получаем данные сотрудника
				$stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ?");
				$stmt->execute([$employeeId]);
				$employee = $stmt->fetch(PDO::FETCH_ASSOC);
				
				if (!$employee) {
					echo json_encode(['error' => 'Сотрудник не найден']);
					exit;
				}
				
				// Получаем правила опозданий
				$rulesStmt = $pdo->query("SELECT late_rule_time, bonus_rule_time FROM late_rules WHERE id = 1 LIMIT 1");
				$work_date_rules = $rulesStmt->fetch(PDO::FETCH_ASSOC);
				$lateStartTime = strtotime($work_date_rules['late_rule_time']);

				// --- НОВАЯ ЛОГИКА: Проверка опозданий за прошлый месяц для увеличения штрафа ---
				$currentMonthForStats = date('n');
				$currentYearForStats = date('Y');

				$prevMonth = $currentMonthForStats - 1;
				$prevYear = $currentYearForStats;
				if ($prevMonth < 1) {
					$prevMonth = 12;
					$prevYear = $currentYearForStats - 1;
				}

				$stmtPrev = $pdo->prepare("
					SELECT COUNT(*) as late_count
					FROM late_records
					WHERE employee_id = ?
					  AND YEAR(work_date) = ?
					  AND MONTH(work_date) = ?
					  AND is_excused = 0
					  AND arrival_time > ? 
				");
				$stmtPrev->execute([$employeeId, $prevYear, $prevMonth, $work_date_rules['late_rule_time']]);
				$prevMonthLateCount = (int)$stmtPrev->fetchColumn();

				$multiplier = 1;
				if ($prevMonthLateCount >= 3) {
					// Проверяем, был ли в прошлом месяце уже двойной штраф
					$prevPrevMonth = $prevMonth - 1;
					$prevPrevYear = $prevYear;
					if ($prevPrevMonth < 1) {
						$prevPrevMonth = 12;
						$prevPrevYear = $prevYear - 1;
					}
					
					$stmtPrevPrev = $pdo->prepare("
						SELECT COUNT(*) as late_count
						FROM late_records
						WHERE employee_id = ?
						  AND YEAR(work_date) = ?
						  AND MONTH(work_date) = ?
						  AND is_excused = 0
						  AND arrival_time > ? 
					");
					$stmtPrevPrev->execute([$employeeId, $prevPrevYear, $prevPrevMonth, $work_date_rules['late_rule_time']]);
					$prevPrevMonthLateCount = (int)$stmtPrevPrev->fetchColumn();
					
					if ($prevPrevMonthLateCount >= 3) {
						$multiplier = 4;
					} else {
						$multiplier = 2;
					}
				}
				// --- КОНЕЦ НОВОЙ ЛОГИКИ ---

				$currentMonth = date('n');
				$currentYear = date('Y');
				
				    // Новая логика начисления премии за опоздания
    // Получаем ВСЕ записи о приходах за месяц (без учёта уважительных причин)
    $stmt = $pdo->prepare("
        SELECT * 
        FROM late_records 
        WHERE employee_id = ? 
          AND YEAR(work_date) = ? 
          AND MONTH(work_date) = ? 
          AND is_excused = 0
    ");
    $stmt->execute([$employeeId, $currentYear, $currentMonth]);
    $allLateRecords = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Переменные для подсчёта статистики
    $lateCount_pol = 0;   // количество опозданий после 10:00
    $totalFine = 0;       // сумма штрафа
    
    // Базовая премия 0
    $bonusPercentage = 0;
    
    // Фиксированные временные метки
    $time_945 = strtotime('09:45:00');
    $time_1000 = strtotime('10:00:00');
    
    foreach ($allLateRecords as $record) {
        $arrivalTime = strtotime($record['arrival_time']);
        
        // Категории
        if ($arrivalTime < $time_945) {
			$bonusPercentage += 7;
		} elseif ($arrivalTime >= $time_945 && $arrivalTime < $time_1000) {
			// ничего не делаем (0)
		} else {
			$bonusPercentage -= 20;
			$lateCount_pol++;
		}
        
    // Ограничиваем процент от 0 до 100
    $bonusPercentage = max(0, min(150, $bonusPercentage));
	
        // Штраф (по старой логике)
        $lateStartTime = strtotime($work_date_rules['late_rule_time']);
        if ($arrivalTime > $lateStartTime) {
            $secondsLate = $arrivalTime - $lateStartTime;
			$minutesLate = floor($secondsLate / 60);
			$fineForRecord = ceil($minutesLate / 10) * 100;
			$totalFine += ($fineForRecord * $multiplier);
        }
    }
    
    
    // Для совместимости оставляем $lateCount_bonus = количество приходов после bonus_rule_time
    $bonusStmt = $pdo->prepare("
        SELECT * 
        FROM late_records 
        WHERE employee_id = ? 
          AND YEAR(work_date) = ? 
          AND MONTH(work_date) = ? 
          AND arrival_time > ?
          AND is_excused = 0
    ");
    $bonusStmt->execute([
        $employeeId, 
        $currentYear, 
        $currentMonth, 
        $work_date_rules['bonus_rule_time']
    ]);
    $bonusRecords = $bonusStmt->fetchAll(PDO::FETCH_ASSOC);
    $lateCount_bonus = count($bonusRecords);
				
				// Статус опозданий
				$lateStatus = $lateCount_pol == 0 ? '✅ Отлично!' : ($lateCount_pol == 1 ? '⚠️⚠️⚠️' : ($lateCount_pol == 2 ? '⚠️ Еще одно опоздание → двойной штраф в следующем месяце' : 'В следующем месяце штраф х2!'));
				
				// Сообщение о бонусе
				$bonusMessage = "";//$bonusPercentage >= 75 ? '🎉 Отличный результат!' : ($bonusPercentage >= 50 ? '👍 Премия утекает!' : ($bonusPercentage >= 25 ? '📈 Старайся до 9:45!' : '📈 Старайся до 9:45!')); //'⚠️ Следующий месяц штраф х2!'
				
				// Выручка за текущий месяц
				$stmt = $pdo->prepare("
					SELECT SUM(revenue) as total_revenue 
					FROM reportsnew 
					WHERE employee_id = ? 
					  AND YEAR(report_date) = ? 
					  AND MONTH(report_date) = ?
				");
				$stmt->execute([$employeeId, $currentYear, $currentMonth]);
				$revenueData = $stmt->fetch(PDO::FETCH_ASSOC);
				$monthlyRevenue = $revenueData['total_revenue'] ?? 0;
				
				// Максимальная выручка за месяц среди продавцов
				$stmtMax = $pdo->prepare("
					SELECT MAX(total) as max_revenue FROM (
						SELECT SUM(r.revenue) as total
						FROM reportsnew r
						JOIN employees e ON e.id = r.employee_id
						WHERE YEAR(r.report_date) = ? AND MONTH(r.report_date) = ?
						  AND e.role = 'employee' AND e.is_active = TRUE
						GROUP BY r.employee_id
					) as sub
				");
				$stmtMax->execute([$currentYear, $currentMonth]);
				$maxRevenueData = $stmtMax->fetch(PDO::FETCH_ASSOC);
				$maxRevenue = $maxRevenueData['max_revenue'] ?? 0;
				
				// Рейтинг продавца по выручке (только продавцы)
				$rankStmt = $pdo->prepare("
					SELECT r.employee_id, SUM(r.revenue) as total
					FROM reportsnew r
					JOIN employees e ON e.id = r.employee_id
					WHERE YEAR(r.report_date) = ? AND MONTH(r.report_date) = ?
					  AND e.role = 'employee' AND e.is_active = TRUE
					GROUP BY r.employee_id
					ORDER BY total DESC
				");
				$rankStmt->execute([$currentYear, $currentMonth]);
				$rankings = $rankStmt->fetchAll(PDO::FETCH_ASSOC);

				$userRank = 0;
				foreach ($rankings as $index => $row) {
					if ($row['employee_id'] == $employeeId) {
						$userRank = $index + 1;
						break;
					}
				}
				
				// Общее количество активных сотрудников
				$totalEmployeesStmt = $pdo->query("SELECT COUNT(*) as total FROM employees WHERE is_active = TRUE AND role = 'employee'");
				$totalEmployeesData = $totalEmployeesStmt->fetch(PDO::FETCH_ASSOC);
				$totalEmployees = $totalEmployeesData['total'] ?? 0;
				
				// Количество отчётов за месяц
				$stmt = $pdo->prepare("
					SELECT COUNT(*) as reports_count 
					FROM reportsnew 
					WHERE employee_id = ? 
					  AND YEAR(report_date) = ? 
					  AND MONTH(report_date) = ?
				");
				$stmt->execute([$employeeId, $currentYear, $currentMonth]);
				$reportsData = $stmt->fetch(PDO::FETCH_ASSOC);
				$reportsCount = $reportsData['reports_count'] ?? 0;
				
				// Всего рабочих дней в месяце
				$totalWorkingDays = date('t');
				$workDaysPercentage = $totalWorkingDays > 0 ? round(($reportsCount / $totalWorkingDays) * 100, 1) : 0;
				
				echo json_encode([
					'success' => true,
					'employee' => [
						'id' => $employee['id'],
						'name' => $employee['last_name'] . ' ' . $employee['first_name'],
						'store' => $employee['store'],
						'role' => $employee['role'],
						'phone' => $employee['phone']
					],
					'stats' => [
						'late_count' => $lateCount_pol,
						'late_status' => $lateStatus,
						'total_fine' => $totalFine,
						'bonus_percentage' => $bonusPercentage,
						'bonus_message' => $bonusMessage,
						'monthly_revenue' => $monthlyRevenue,
						'reports_count' => $reportsCount,
						'work_days_percentage' => $workDaysPercentage,
						'current_month' => $currentMonth,
						'current_year' => $currentYear,
						'month_name' => [
							1 => 'Январь', 2 => 'Февраль', 3 => 'Март', 4 => 'Апрель',
							5 => 'Май', 6 => 'Июнь', 7 => 'Июль', 8 => 'Август',
							9 => 'Сентябрь', 10 => 'Октябрь', 11 => 'Ноябрь', 12 => 'Декабрь'
						][$currentMonth],
						'max_revenue' => $maxRevenue,
						'user_rank' => $userRank,
						'total_employees' => $totalEmployees
					]
				]);
				
			} catch (Exception $e) {
            echo json_encode(['error' => 'Ошибка при получении статистики: ' . $e->getMessage()]);
        }
        break;
		
		case 'add_expired_products':
			$user = getCurrentUser($pdo);
			if (!$user) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$productsJson = $_POST['products'] ?? '[]';
			$products = json_decode($productsJson, true);

			if (json_last_error() !== JSON_ERROR_NONE) {
				echo json_encode(['error' => 'Ошибка в формате данных товаров: ' . json_last_error_msg()]);
				exit;
			}

			if (!is_array($products)) {
				echo json_encode(['error' => 'Некорректные данные товаров']);
				exit;
			}
			$store = $_POST['store'] ?? '';
			if (!checkAccess($user, 'manager')) {
				$store = $user['store'];
			}
			
			if (empty($products) || empty($store)) {
				echo json_encode(['error' => 'Необходимо указать товары и магазин']);
				exit;
			}
			
			try {
				// Подключение к сторонней базе
				$kodPdo = new PDO("mysql:host=localhost;dbname=u1677858_kod;charset=utf8mb4", 'u1677858_zayavki', 'qwertyasd100');
				$kodPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				
				// Подключаемся к текущей базе для сохранения просрочки
				$pdo->beginTransaction();
				
				$insertedCount = 0;
				
				foreach ($products as $product) {
					$name = $product['name'] ?? '';
					$expiryDate = $product['expiry_date'] ?? '';
					$quantity = (int)($product['quantity'] ?? 0);
					
					if (empty($name) || empty($expiryDate) || $quantity <= 0) {
						continue;
					}
					
					// Ищем код товара в базе u1677858_kod
					$kodStmt = $kodPdo->prepare("SELECT kod FROM byfer WHERE name_byfer LIKE ? LIMIT 1");
					$kodStmt->execute(['%' . $name . '%']);
					$kodResult = $kodStmt->fetch(PDO::FETCH_ASSOC);
					$productKod = $kodResult ? $kodResult['kod'] : '';
					
					// Сохраняем в таблицу просрочки в текущей базе
					$insertStmt = $pdo->prepare("
						INSERT INTO expired_products (store, product_name, product_kod, expiry_date, quantity, comment, created_by, created_at)
						VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
					");
					$insertStmt->execute([$store, $name, $productKod, $expiryDate, $quantity, $product['comment'] ?? '', $user['id']]);
					$newProductId = $pdo->lastInsertId();

					// Записываем в лог
					$logStmt = $pdo->prepare("
						INSERT INTO expired_products_log (product_id, action, new_data, changed_by, changed_at)
						VALUES (?, 'add', ?, ?, NOW())
					");
					$logStmt->execute([$newProductId, json_encode([
						'store' => $store,
						'product_name' => $name,
						'product_kod' => $productKod,
						'expiry_date' => $expiryDate,
						'quantity' => $quantity,
						'comment' => $product['comment'] ?? ''
					], JSON_UNESCAPED_UNICODE), $user['id']]);

					$insertedCount++;
				}
				
				$pdo->commit();
				
				echo json_encode([
					'success' => true,
					'message' => "Добавлено товаров: {$insertedCount}"
				]);
				
			} catch (Exception $e) {
				if (isset($pdo)) {
					$pdo->rollBack();
				}
				echo json_encode(['error' => 'Ошибка при сохранении: ' . $e->getMessage()]);
			}
			break;

		case 'get_expired_products':
			$user = getCurrentUser($pdo);
			if (!$user) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$store = $_GET['store'] ?? '';
			// Если пользователь - продавец, показываем только его магазин
			if (!checkAccess($user, 'manager')) {
				$store = $user['store'];
			}
			$sort = $_GET['sort'] ?? 'expiry_date';
			
			$where = "WHERE 1=1";
			$params = [];
			
			if ($store) {
				$where .= " AND ep.store = ?";
				$params[] = $store;
			}
			
			$orderBy = "ORDER BY ep.expiry_date ASC, ep.product_name ASC";
			if ($sort === 'name') {
				$orderBy = "ORDER BY ep.product_name ASC, ep.expiry_date ASC";
			}
			
			$stmt = $pdo->prepare("
				SELECT ep.*, 
					   CONCAT(e.last_name, ' ', e.first_name) as created_by_name
				FROM expired_products ep
				LEFT JOIN employees e ON e.id = ep.created_by
				$where
				$orderBy
			");
			$stmt->execute($params);
			$allProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
			
			// Разделяем на две группы: просроченные и с истекающим сроком
			$today = date('Y-m-d');
			$expiredProducts = []; // Уже просроченные
			$expiringProducts = []; // Ещё не просроченные
			
			foreach ($allProducts as $product) {
				if ($product['expiry_date'] < $today) {
					$expiredProducts[] = $product;
				} else {
					$expiringProducts[] = $product;
				}
			}
			
			$stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
			
			echo json_encode([
				'success' => true,
				'expired_products' => $expiredProducts,     // Просроченные
				'expiring_products' => $expiringProducts,   // С истекающим сроком
				'products' => $allProducts,                 // Все (для обратной совместимости)
				'stores' => $stores,
				'today' => $today
			]);
			break;

		case 'delete_expired_product':
			$user = getCurrentUser($pdo);
			if (!$user) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$productId = $_POST['product_id'] ?? 0;
			
			if (!$productId) {
				echo json_encode(['error' => 'Не указан ID товара']);
				exit;
			}
			
			try {
				// Если пользователь - продавец, проверяем что товар из его магазина
				if (!checkAccess($user, 'manager')) {
					$checkStmt = $pdo->prepare("SELECT store FROM expired_products WHERE id = ?");
					$checkStmt->execute([$productId]);
					$product = $checkStmt->fetch(PDO::FETCH_ASSOC);
					if (!$product || $product['store'] != $user['store']) {
						echo json_encode(['error' => 'Доступ запрещён']);
						exit;
					}
				}
				
				// Получаем данные товара для лога
				$oldStmt = $pdo->prepare("SELECT * FROM expired_products WHERE id = ?");
				$oldStmt->execute([$productId]);
				$oldData = $oldStmt->fetch(PDO::FETCH_ASSOC);

				$stmt = $pdo->prepare("DELETE FROM expired_products WHERE id = ?");
				$stmt->execute([$productId]);

				// Записываем в лог
				$logStmt = $pdo->prepare("
					INSERT INTO expired_products_log (product_id, action, old_data, changed_by, changed_at)
					VALUES (?, 'delete', ?, ?, NOW())
				");
				$logStmt->execute([$productId, json_encode($oldData, JSON_UNESCAPED_UNICODE), $user['id']]);

				echo json_encode([
					'success' => true,
					'message' => 'Товар удалён из просрочки'
				]);
			} catch (Exception $e) {
				echo json_encode(['error' => 'Ошибка при удалении: ' . $e->getMessage()]);
			}
		break;
		
		case 'update_expired_product':
			$user = getCurrentUser($pdo);
			if (!$user) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
			
			$productId = $_POST['product_id'] ?? 0;
			$store = $_POST['store'] ?? '';
			if (!checkAccess($user, 'manager')) {
				$store = $user['store'];
			}
			$productName = $_POST['product_name'] ?? '';
			$expiryDate = $_POST['expiry_date'] ?? '';
			$quantity = (int)($_POST['quantity'] ?? 0);
			
			if (!$productId || empty($store) || empty($productName) || empty($expiryDate) || $quantity <= 0) {
				echo json_encode(['error' => 'Все поля обязательны для заполнения']);
				exit;
			}
			
			try {
				// Ищем код товара в базе u1677858_kod
				$kodPdo = new PDO("mysql:host=localhost;dbname=u1677858_kod;charset=utf8mb4", 'u1677858_zayavki', 'qwertyasd100');
				$kodPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				
				$kodStmt = $kodPdo->prepare("SELECT kod FROM byfer WHERE name_byfer LIKE ? LIMIT 1");
				$kodStmt->execute(['%' . $productName . '%']);
				$kodResult = $kodStmt->fetch(PDO::FETCH_ASSOC);
				$productKod = $kodResult ? $kodResult['kod'] : '';
				
				// Обновляем запись
				$comment = $_POST['comment'] ?? '';
				$stmt = $pdo->prepare("
					UPDATE expired_products 
					SET store = ?, product_name = ?, product_kod = ?, expiry_date = ?, quantity = ?, comment = ?
					WHERE id = ?
				");
				// Получаем старые данные для лога
				$oldStmt = $pdo->prepare("SELECT * FROM expired_products WHERE id = ?");
				$oldStmt->execute([$productId]);
				$oldData = $oldStmt->fetch(PDO::FETCH_ASSOC);

				$stmt->execute([$store, $productName, $productKod, $expiryDate, $quantity, $comment, $productId]);

				// Записываем в лог
				$logStmt = $pdo->prepare("
					INSERT INTO expired_products_log (product_id, action, old_data, new_data, changed_by, changed_at)
					VALUES (?, 'update', ?, ?, ?, NOW())
				");
				$logStmt->execute([$productId, json_encode($oldData), json_encode([
					'store' => $store,
					'product_name' => $productName,
					'product_kod' => $productKod,
					'expiry_date' => $expiryDate,
					'quantity' => $quantity,
					'comment' => $comment
				], JSON_UNESCAPED_UNICODE), $user['id']]);

				echo json_encode([
					'success' => true,
					'message' => 'Товар обновлён'
				]);
				
			} catch (Exception $e) {
				echo json_encode(['error' => 'Ошибка при обновлении: ' . $e->getMessage()]);
			}
			break;
		case 'update_comment_only':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    $productId = $_POST['product_id'] ?? 0;
    $comment = $_POST['comment'] ?? '';
    
    if (!$productId) {
        echo json_encode(['error' => 'Не указан ID товара']);
        exit;
    }
    
    try {
        // Проверяем права доступа
        if (!checkAccess($user, 'manager')) {
			$checkStmt = $pdo->prepare("SELECT store FROM expired_products WHERE id = ?");
			$checkStmt->execute([$productId]);
			$product = $checkStmt->fetch(PDO::FETCH_ASSOC);
			if (!$product || $product['store'] != $user['store']) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
		}
        
        // Получаем старые данные для лога
        $oldStmt = $pdo->prepare("SELECT * FROM expired_products WHERE id = ?");
        $oldStmt->execute([$productId]);
        $oldData = $oldStmt->fetch(PDO::FETCH_ASSOC);
        
        // Обновляем только комментарий
        $stmt = $pdo->prepare("
            UPDATE expired_products 
            SET comment = ?
            WHERE id = ?
        ");
        $stmt->execute([$comment, $productId]);
        
        // Записываем в лог
        $logStmt = $pdo->prepare("
            INSERT INTO expired_products_log (product_id, action, old_data, new_data, changed_by, changed_at)
            VALUES (?, 'update_comment', ?, ?, ?, NOW())
        ");
        $logStmt->execute([$productId, json_encode(['comment' => $oldData['comment'] ?? '']), json_encode(['comment' => $comment]), $user['id']]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Комментарий обновлён'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['error' => 'Ошибка при обновлении комментария: ' . $e->getMessage()]);
    }
    break;
	
	case 'update_quantity_only':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    $productId = $_POST['product_id'] ?? 0;
    $quantity = (int)($_POST['quantity'] ?? 0);
    
    if (!$productId) {
        echo json_encode(['error' => 'Не указан ID товара']);
        exit;
    }
    
    if ($quantity <= 0) {
        echo json_encode(['error' => 'Количество должно быть больше 0']);
        exit;
    }
    
    try {
        // Проверяем права доступа
       if (!checkAccess($user, 'manager')) {
			$checkStmt = $pdo->prepare("SELECT store FROM expired_products WHERE id = ?");
			$checkStmt->execute([$productId]);
			$product = $checkStmt->fetch(PDO::FETCH_ASSOC);
			if (!$product || $product['store'] != $user['store']) {
				echo json_encode(['error' => 'Доступ запрещён']);
				exit;
			}
		}
        
        // Получаем старые данные для лога
        $oldStmt = $pdo->prepare("SELECT * FROM expired_products WHERE id = ?");
        $oldStmt->execute([$productId]);
        $oldData = $oldStmt->fetch(PDO::FETCH_ASSOC);
        
        // Обновляем только количество
        $stmt = $pdo->prepare("
            UPDATE expired_products 
            SET quantity = ?
            WHERE id = ?
        ");
        $stmt->execute([$quantity, $productId]);
        
        // Записываем в лог
        $logStmt = $pdo->prepare("
            INSERT INTO expired_products_log (product_id, action, old_data, new_data, changed_by, changed_at)
            VALUES (?, 'update_quantity', ?, ?, ?, NOW())
        ");
        $logStmt->execute([$productId, json_encode(['quantity' => $oldData['quantity'] ?? 0]), json_encode(['quantity' => $quantity]), $user['id']]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Количество обновлено'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['error' => 'Ошибка при обновлении количества: ' . $e->getMessage()]);
    }
    break;
	
	case 'get_pet_orders':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    
    $orderId = $_GET['order_id'] ?? 0;
    $store = $_GET['store'] ?? '';
    $status = $_GET['status'] ?? 'pending';
    
    try {
        if ($orderId) {
            // Получаем конкретную заявку по ID
            $stmt = $pdo->prepare("SELECT * FROM pet_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Проверка доступа для продавцов
            if (!checkAccess($user, 'manager')) {
				if ($order && $order['store'] !== $user['store']) {
					echo json_encode(['error' => 'Доступ запрещён']);
					exit;
				}
			}
            
            echo json_encode([
                'success' => true,
                'order' => $order,
                'can_edit' => ($order && $order['status'] === 'pending')
            ]);
        } else {
            // Для продавцов проверяем доступ по IP
            if (!checkAccess($user, 'manager')) {
                $userIp = getUserIp();
                $storeByIp = getStoreByIp($pdo, $userIp);
                $allowedStore = $storeByIp ? $storeByIp : $user['store'];
                
                if ($store !== $allowedStore && $store !== '') {
                    echo json_encode(['error' => 'Доступ запрещён']);
                    exit;
                }
                $store = $allowedStore;
            }
            
            if (empty($store)) {
                echo json_encode(['error' => 'Магазин не указан']);
                exit;
            }
            
            $stmt = $pdo->prepare("
                SELECT * FROM pet_orders 
                WHERE store = ? AND status = ?
                ORDER BY order_date DESC
                LIMIT 1
            ");
            $stmt->execute([$store, $status]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'success' => true,
                'order' => $order,
                'can_edit' => ($status === 'pending')
            ]);
        }
    } catch (Exception $e) {
        echo json_encode(['error' => 'Ошибка получения заявки: ' . $e->getMessage()]);
    }
    break;

case 'save_pet_order':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    
    $store = $_POST['store'] ?? '';
    $size_05 = (int)($_POST['size_05'] ?? 0);
    $size_1 = (int)($_POST['size_1'] ?? 0);
    $size_15 = (int)($_POST['size_15'] ?? 0);
    $orderId = (int)($_POST['order_id'] ?? 0);
    
    if (empty($store)) {
        echo json_encode(['error' => 'Магазин не указан']);
        exit;
    }
    
    if (!checkAccess($user, 'manager')) {
		if ($store !== $user['store']) {
			echo json_encode(['error' => 'Доступ запрещён']);
			exit;
		}
	}
    
    try {
        if ($orderId) {
            // Редактируем существующую заявку (только если она не отправлена)
            $stmt = $pdo->prepare("SELECT status FROM pet_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $existing = $stmt->fetch();
            
            if (!$existing || $existing['status'] === 'sent') {
                echo json_encode(['error' => 'Нельзя редактировать отправленную заявку']);
                exit;
            }
            
            $stmt = $pdo->prepare("
                UPDATE pet_orders 
                SET size_05 = ?, size_1 = ?, size_15 = ?, employee_id = ?, order_date = NOW()
                WHERE id = ? AND status = 'pending'
            ");
            $stmt->execute([$size_05, $size_1, $size_15, $user['id'], $orderId]);
            $message = "Заявка обновлена";
        } else {
            // Проверяем, есть ли уже неотправленная заявка
            $stmt = $pdo->prepare("
                SELECT id FROM pet_orders 
                WHERE store = ? AND status = 'pending'
            ");
            $stmt->execute([$store]);
            $existing = $stmt->fetch();
            
            if ($existing) {
                // Обновляем существующую
                $stmt = $pdo->prepare("
                    UPDATE pet_orders 
                    SET size_05 = ?, size_1 = ?, size_15 = ?, employee_id = ?, order_date = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$size_05, $size_1, $size_15, $user['id'], $existing['id']]);
                $message = "Заявка обновлена";
            } else {
                // Создаём новую
                $stmt = $pdo->prepare("
                    INSERT INTO pet_orders (store, size_05, size_1, size_15, employee_id, order_date, status)
                    VALUES (?, ?, ?, ?, ?, NOW(), 'pending')
                ");
                $stmt->execute([$store, $size_05, $size_1, $size_15, $user['id']]);
                $message = "Заявка сохранена";
            }
        }
        
        echo json_encode([
            'success' => true,
            'message' => $message
        ]);
    } catch (Exception $e) {
        echo json_encode(['error' => 'Ошибка сохранения заявки: ' . $e->getMessage()]);
    }
    break;

case 'delete_pet_order':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    
    $orderId = $_POST['order_id'] ?? 0;
    
    if (!$orderId) {
        echo json_encode(['error' => 'Не указан ID заявки']);
        exit;
    }
    
    // Получаем информацию о заявке
    $stmt = $pdo->prepare("SELECT store, status FROM pet_orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        echo json_encode(['error' => 'Заявка не найдена']);
        exit;
    }
    
    // Проверка: удалить можно только заявку со статусом 'pending'
    if ($order['status'] !== 'pending') {
        echo json_encode(['error' => 'Нельзя удалить отправленную заявку']);
        exit;
    }
    
    // Проверка доступа: продавец может удалить только свою заявку (своего магазина)
    if (!checkAccess($user, 'manager')) {
		if ($order['store'] !== $user['store']) {
			echo json_encode(['error' => 'Доступ запрещён']);
			exit;
		}
	}
    
    try {
        $stmt = $pdo->prepare("DELETE FROM pet_orders WHERE id = ?");
        $stmt->execute([$orderId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Заявка удалена'
        ]);
    } catch (Exception $e) {
        echo json_encode(['error' => 'Ошибка при удалении: ' . $e->getMessage()]);
    }
    break;

case 'get_all_pet_orders':
    $user = getCurrentUser($pdo);
    if (!$user) {
        echo json_encode(['error' => 'Не авторизован']);
        exit;
    }
    
    $store = $_GET['store'] ?? '';
    
    // Для продавцов ограничиваем их магазином
    if (!checkAccess($user, 'manager')) {
		$store = $user['store'];
	}
    
    $where = "WHERE 1=1";
    $params = [];
    
    if ($store) {
        $where .= " AND po.store = ?";  // Исправлено: указали таблицу po.
        $params[] = $store;
    }
    
    $stmt = $pdo->prepare("
        SELECT po.*, 
               CONCAT(e.last_name, ' ', e.first_name) as employee_name
        FROM pet_orders po
        LEFT JOIN employees e ON e.id = po.employee_id
        $where
        ORDER BY po.order_date DESC
    ");
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'orders' => $orders
    ]);
    break;
	
	case 'upload_employee_photo':
    $user = getCurrentUser($pdo);
    if (!$user || !checkAccess($user, 'manager')) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    $employeeId = $_POST['employee_id'] ?? 0;
    if (!$employeeId) {
        echo json_encode(['error' => 'Не указан ID сотрудника']);
        exit;
    }
    
    if (!isset($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => 'Ошибка загрузки файла']);
        exit;
    }
    
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
    if (!in_array($_FILES['photo']['type'], $allowedTypes)) {
        echo json_encode(['error' => 'Разрешены только изображения JPG и PNG']);
        exit;
    }
    
    $uploadDir = 'employees/';
    if (!file_exists($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    
    $photoPath = $uploadDir . $employeeId . '.jpg';
    
    // Конвертируем в JPG если нужно
    if ($_FILES['photo']['type'] === 'image/png') {
        $img = imagecreatefrompng($_FILES['photo']['tmp_name']);
        imagejpeg($img, $photoPath, 90);
        imagedestroy($img);
    } else {
        move_uploaded_file($_FILES['photo']['tmp_name'], $photoPath);
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Фото обновлено',
        'photo_url' => $photoPath
    ]);
    break;
	
	case 'get_incassations':
    // Проверяем, что пользователь имеет id=5
    $user = getCurrentUser($pdo);
    if (!$user || $user['id'] != 5) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;
    $storeName = $_GET['store'] ?? '';
    
    // Базовый WHERE с JOIN на stores
    $sql = "
        SELECT r.id, r.report_date, r.encashment,
               COALESCE(s.name, 'Неизвестно') as store_name,
               COALESCE(ic.is_checked, 0) as is_checked
        FROM reportsnew r
        LEFT JOIN stores s ON s.id = r.store
        LEFT JOIN incassation_checks ic ON ic.report_id = r.id
        WHERE r.encashment > 0
		 AND r.report_date >= '2026-05-01'
    ";
    $params = [];
    
    if ($storeName) {
        $sql .= " AND s.name = ?";
        $params[] = $storeName;
    }
    
    // Получаем статистику
    $statsSql = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN COALESCE(ic.is_checked, 0) = 1 THEN 1 ELSE 0 END) as checked,
            SUM(CASE WHEN COALESCE(ic.is_checked, 0) = 0 THEN 1 ELSE 0 END) as unchecked
        FROM reportsnew r
        LEFT JOIN stores s ON s.id = r.store
        LEFT JOIN incassation_checks ic ON ic.report_id = r.id
        WHERE r.encashment > 0
		 AND r.report_date >= '2026-05-01'
    ";
    if ($storeName) {
        $statsSql .= " AND s.name = ?";
    }
    
    $statsStmt = $pdo->prepare($statsSql);
    $statsStmt->execute($params);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    
    // Получаем список с пагинацией - LIMIT и OFFSET вставляем напрямую (без плейсхолдеров)
    $sql .= " ORDER BY r.report_date DESC LIMIT " . (int)$limit . " OFFSET " . (int)$offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $incassations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Форматируем
    foreach ($incassations as &$inc) {
        $inc['store'] = $inc['store_name'];
        $inc['encashment'] = (int)$inc['encashment'];
        $inc['is_checked'] = (int)$inc['is_checked'];
        unset($inc['store_name']);
    }
    
    $hasMore = count($incassations) == $limit;
    
    echo json_encode([
        'success' => true,
        'incassations' => $incassations,
        'stats' => [
            'total' => (int)($stats['total'] ?? 0),
            'checked' => (int)($stats['checked'] ?? 0),
            'unchecked' => (int)($stats['unchecked'] ?? 0)
        ],
        'has_more' => $hasMore
    ]);
    break;
	
    case 'toggle_incassation_check':
    // Проверяем, что пользователь имеет id=5
    $user = getCurrentUser($pdo);
    if (!$user || $user['id'] != 5) {
        echo json_encode(['error' => 'Доступ запрещён']);
        exit;
    }
    
    $reportId = $_POST['incassation_id'] ?? 0;
    $isChecked = (int)($_POST['is_checked'] ?? 0);
    
    if (!$reportId) {
        echo json_encode(['error' => 'Не указан ID отчёта']);
        exit;
    }
    
    // Создаём таблицу если не существует
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `incassation_checks` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `report_id` int(11) NOT NULL,
            `is_checked` tinyint(1) NOT NULL DEFAULT 0,
            `checked_by` int(11) DEFAULT NULL,
            `checked_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `report_id` (`report_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    // Вставляем или обновляем - используем REPLACE или INSERT ... ON DUPLICATE KEY UPDATE
    $stmt = $pdo->prepare("
        INSERT INTO incassation_checks (report_id, is_checked, checked_by, checked_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
        is_checked = ?, checked_by = ?, checked_at = NOW()
    ");
    $stmt->execute([$reportId, $isChecked, $user['id'], $isChecked, $user['id']]);
    
    // Получаем данные отчёта для ответа
    $stmt = $pdo->prepare("
        SELECT r.id, r.report_date, r.encashment, COALESCE(s.name, 'Неизвестно') as store_name
        FROM reportsnew r
        LEFT JOIN stores s ON s.id = r.store
        WHERE r.id = ?
    ");
    $stmt->execute([$reportId]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$report) {
        echo json_encode(['error' => 'Отчёт не найден']);
        exit;
    }
    
    // Обновлённая статистика
    $statsStmt = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN COALESCE(ic.is_checked, 0) = 1 THEN 1 ELSE 0 END) as checked,
            SUM(CASE WHEN COALESCE(ic.is_checked, 0) = 0 THEN 1 ELSE 0 END) as unchecked
        FROM reportsnew r
        LEFT JOIN incassation_checks ic ON ic.report_id = r.id
        WHERE r.encashment > 0
		 AND r.report_date >= '2026-05-01'
    ");
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'incassation' => [
            'id' => (int)$reportId,
            'report_date' => $report['report_date'],
            'encashment' => (int)$report['encashment'],
            'store' => $report['store_name'],
            'is_checked' => $isChecked
        ],
        'stats' => [
            'total' => (int)($stats['total'] ?? 0),
            'checked' => (int)($stats['checked'] ?? 0),
            'unchecked' => (int)($stats['unchecked'] ?? 0)
        ]
    ]);
    break;
	
    default:
        echo json_encode(['error' => 'Неизвестное действие']);
}