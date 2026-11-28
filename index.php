<?php
session_start();
/*if (isset($_SESSION['user_id']) && !in_array($_SESSION['user_id'], [5, 78])) {
    die('<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Технические работы</title><style>body{font-family:Arial;text-align:center;padding:50px;background:#1e293b;color:white;}h1{color:#f59e0b;}</style></head><body><h1>🔧 Технические работы</h1><p>Сайт временно недоступен.<br>Ведутся работы по модернизации и обновлению.</p></body></html>');
}*/
header('Content-Type: text/html; charset=utf-8');

include("configpass.php");

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

// Список магазинов
$stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];

// Функции для работы с пользователем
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
    
    return $roleHierarchy[$user['role']] >= $roleHierarchy[$requiredRole];
}

function formatCurrency($amount) {
    return number_format($amount, 0, ',', ' ') . ' ₽';
}

// Обработка форм
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'login') {
        $phone = $_POST['phone'] ?? '';
        $password = $_POST['password'] ?? '';
        
        $stmt = $pdo->prepare("SELECT * FROM employees WHERE phone = ? AND is_active = TRUE");
        $stmt->execute([$phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && $password === $user['password']) {
			$_SESSION['user_id'] = $user['id'];
			$_SESSION['user_role'] = $user['role'];
			header('Location: index.php');
			exit;
		}
	}
    
    if ($action === 'logout') {
        session_destroy();
        header('Location: index.php');
        exit;
    }
    
    // Проверяем авторизацию для остальных действий
    $user = getCurrentUser($pdo);
    if (!$user) {
        header('Location: index.php');
        exit;
    }
    
    // Обработка отчёта
    if ($action === 'save_report') {
        $reportId = $_POST['report_id'] ?? null;
        $reportDate = $_POST['report_date'] ?? date('Y-m-d');
        $store = $_POST['store'] ?? $user['store'];
        
        $data = [
            'cash_start' => (int)$_POST['cash_start'],
            'purchase' => (int)$_POST['purchase'],
            'purchase_comment' => $_POST['purchase_comment'],
            'expense' => (int)$_POST['expense'],
            'expense_comment' => $_POST['expense_comment'],
            'income' => (int)$_POST['income'],
            'encashment' => (int)$_POST['encashment'],
            'revenue' => (int)$_POST['revenue'],
            'cashless' => (int)$_POST['cashless'],
            'cash_end' => (int)$_POST['cash_end'],
            'employee_id' => $user['id'],
            'store' => $store,
            'report_date' => $reportDate
        ];
        
        if ($reportId) {
            // Редактирование существующего отчёта
            $stmt = $pdo->prepare("
                UPDATE reportsnew 
                SET cash_start = ?, purchase = ?, purchase_comment = ?, expense = ?, expense_comment = ?, 
                    income = ?, encashment = ?, revenue = ?, cashless = ?, cash_end = ?, 
                    store = ?, report_date = ?, updated_at = NOW() 
                WHERE id = ? AND employee_id = ?
            ");
            $stmt->execute([
                $data['cash_start'], $data['purchase'], $data['purchase_comment'], $data['expense'],
                $data['expense_comment'], $data['income'], $data['encashment'], $data['revenue'],
                $data['cashless'], $data['cash_end'], $data['store'], $data['report_date'],
                $reportId, $user['id']
            ]);
            $message = "Отчёт успешно обновлён";
        } else {
            // Создание нового отчёта
            $stmt = $pdo->prepare("
                INSERT INTO reportsnew (employee_id, report_date, store, cash_start, purchase, purchase_comment, 
                    expense, expense_comment, income, encashment, revenue, cashless, cash_end)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $data['employee_id'], $data['report_date'], $data['store'], $data['cash_start'],
                $data['purchase'], $data['purchase_comment'], $data['expense'], $data['expense_comment'],
                $data['income'], $data['encashment'], $data['revenue'], $data['cashless'], $data['cash_end']
            ]);
            $message = "Отчёт успешно сохранён";
        }
    }
    
    // Добавление сотрудника
    if ($action === 'add_employee' && checkAccess($user, 'manager')) {
        $lastName = $_POST['last_name'];
        $firstName = $_POST['first_name'];
        $phone = preg_replace('/[^0-9]/', '', $_POST['phone']); // Оставляем только цифры
        $plainPassword = $_POST['password'];
        $store = $_POST['store'];
        $role = $_POST['role'];
        
        $plainPassword = $_POST['password'] ?? '';
        
        $stmt = $pdo->prepare("
            INSERT INTO employees (last_name, first_name, phone, password, store, role, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$lastName, $firstName, $phone, $hashedPassword, $store, $role, $user['id']]);
        $employeeMessage = "Сотрудник успешно добавлен";
    }
    
    // Блокировка сотрудника
    if ($action === 'toggle_employee' && checkAccess($user, 'manager')) {
        $employeeId = $_POST['employee_id'];
        $isActive = $_POST['is_active'] === 'true' ? 0 : 1;
        
        $stmt = $pdo->prepare("UPDATE employees SET is_active = ? WHERE id = ?");
        $stmt->execute([$isActive, $employeeId]);
        $employeeMessage = "Статус сотрудника изменён";
    }
    
    // Удаление отчёта
    if ($action === 'delete_report' && checkAccess($user, 'manager')) {
        $reportId = $_POST['report_id'];
        
        $stmt = $pdo->prepare("DELETE FROM reportsnew WHERE id = ?");
        $stmt->execute([$reportId]);
        $reportMessage = "Отчёт удалён";
    }
    
    // Редактирование отчёта (для руководителей)
    if ($action === 'edit_report_admin' && checkAccess($user, 'manager')) {
        $reportId = $_POST['report_id'];
        $employeeId = $_POST['employee_id'];
        $store = $_POST['store'];
        $reportDate = $_POST['report_date'];
        
        // Получаем старые значения
        $stmt = $pdo->prepare("SELECT * FROM reportsnew WHERE id = ?");
        $stmt->execute([$reportId]);
        $oldReport = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Обновляем отчёт
        $stmt = $pdo->prepare("
            UPDATE reportsnew 
            SET employee_id = ?, store = ?, report_date = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$employeeId, $store, $reportDate, $reportId]);
        
        // Записываем изменения в историю
        if ($oldReport) {
            $changes = [];
            if ($oldReport['employee_id'] != $employeeId) {
                $changes[] = ['employee_id', $oldReport['employee_id'], $employeeId];
            }
            if ($oldReport['store'] != $store) {
                $changes[] = ['store', $oldReport['store'], $store];
            }
            if ($oldReport['report_date'] != $reportDate) {
                $changes[] = ['report_date', $oldReport['report_date'], $reportDate];
            }
            
            foreach ($changes as $change) {
                $stmt = $pdo->prepare("
                    INSERT INTO report_history (report_id, changed_by, field_name, old_value, new_value)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$reportId, $user['id'], $change[0], $change[1], $change[2]]);
            }
        }
        
        $reportMessage = "Отчёт обновлён";
    }
}

// Получаем текущего пользователя
$user = getCurrentUser($pdo);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Пивляндия</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --secondary: #10b981;
            --accent: #8b5cf6;
            --bg: #f8fafc;
            --card-bg: #ffffff;
            --text: #1e293b;
            --text-secondary: #64748b;
            --border: #e2e8f0;
            --success: #10b981;
            --warning: #f59e0b;
            --error: #ef4444;
            --sidebar: #1e293b;
            --sidebar-text: #f1f5f9;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
        }
        
        /* Авторизация */
        .auth-container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
        }
        
        .auth-card {
            background: var(--card-bg);
            border-radius: 16px;
            padding: 2.5rem;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        .auth-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .auth-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
            margin: 0 auto 1rem;
        }
        
        .auth-title {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .auth-subtitle {
            color: var(--text-secondary);
            font-size: 0.875rem;
        }
        
        .form-group {
            margin-bottom: 1.25rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            color: var(--text-secondary);
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .form-input {
            width: 100%;
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 0.875rem 1rem;
            color: var(--text);
            font-family: 'Inter', sans-serif;
            font-size: 1rem;
            transition: all 0.2s;
        }
        
        .form-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        .btn {
            background: var(--primary);
            border: none;
            color: white;
            padding: 0.875rem 1.5rem;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            transition: all 0.2s;
            font-size: 1rem;
            font-weight: 500;
            width: 100%;
        }
        
        .btn:hover {
            background: var(--primary-dark);
        }
        
        .btn-secondary {
            background: var(--bg);
            border: 1px solid var(--border);
            color: var(--text);
        }
        
        .btn-secondary:hover {
            background: #f1f5f9;
        }
        
        .btn-danger {
            background: var(--error);
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .btn-success {
            background: var(--success);
        }
        
        .btn-success:hover {
            background: #059669;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
        }
        
        .alert-error {
            background: #fee2e2;
            border: 1px solid #fecaca;
            color: #dc2626;
        }
        
        .alert-success {
            background: #d1fae5;
            border: 1px solid #a7f3d0;
            color: #059669;
        }
        
        /* Основной контейнер */
        .container {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            width: 280px;
            background: var(--sidebar);
            display: flex;
            flex-direction: column;
            position: fixed;
            height: 100vh;
            z-index: 100;
        }
        
        .logo {
            padding: 1.5rem;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: white;
        }
        
        .logo-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }
        
        .logo-text h1 {
            font-size: 1.25rem;
            font-weight: 700;
            color: white;
        }
        
        .logo-text p {
            font-size: 0.75rem;
            color: rgba(255,255,255,0.7);
        }
        
        .user-info {
			padding: 1.5rem;
			border-bottom: 1px solid rgba(255,255,255,0.1);
			color: var(--sidebar-text);
		}
        
        .user-avatar {
			width: 40px;
			height: 40px;
			border-radius: 50%;
			display: flex;
			align-items: center;
			justify-content: center;
			overflow: hidden;
		}
        
        .user-details h3 {
            font-size: 1rem;
            font-weight: 600;
            color: white;
        }
        
        .user-details p {
            font-size: 0.75rem;
            color: rgba(255,255,255,0.7);
        }
        
        .nav {
            padding: 1rem 0;
            flex: 1;
        }
        
        .nav-item {
            padding: 0.75rem 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            color: var(--sidebar-text);
            text-decoration: none;
            transition: all 0.2s;
            border-left: 3px solid transparent;
        }
        
        .nav-item:hover {
            background: rgba(255, 255, 255, 0.1);
            border-left-color: var(--primary);
        }
        
        .nav-item.active {
            background: rgba(255, 255, 255, 0.15);
            border-left-color: var(--primary);
        }
        
        .nav-item i {
            width: 20px;
            text-align: center;
        }
        
        .logout {
            margin-top: auto;
            padding: 1.5rem;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        
        /* Main Content */
        .main {
            flex: 1;
            margin-left: 280px;
            padding: 2rem;
        }
        
        .header {
            margin-bottom: 2rem;
        }
        
        .header h1 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .header p {
            color: var(--text-secondary);
        }
        
        .card {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            margin-bottom: 2rem;
            border: 1px solid var(--border);
        }
        
        .card-title {
            font-size: 1.25rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .card-title i {
            color: var(--primary);
        }
        
        /* Форма отчёта */
        .report-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
        }
        
        .form-section {
            background: var(--bg);
            padding: 1.5rem;
            border-radius: 8px;
            border: 1px solid var(--border);
        }
        
        .form-section h3 {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .form-actions {
            display: flex;
            gap: 1rem;
            margin-top: 2rem;
            grid-column: 1 / -1;
        }
        
        /* Таблицы */
        .table-container {
            overflow-x: auto;
            border-radius: 8px;
            border: 1px solid var(--border);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }
        
        thead {
            background: var(--bg);
        }
        
        th {
            padding: 1rem;
            text-align: left;
            font-weight: 600;
            font-size: 0.875rem;
            color: var(--text-secondary);
            border-bottom: 1px solid var(--border);
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid var(--border);
        }
        
        tr:hover {
            background: var(--bg);
        }
        
        .badge {
            padding: 0.25rem 0.75rem;
            border-radius: 1rem;
            font-size: 0.75rem;
            font-weight: 500;
            display: inline-block;
        }
        
        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }
		
        .badge-warning2 {
            background: #ffffff;
            color: #92400e;
        }
        
        .badge-error {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-info {
            background: #dbeafe;
            color: #1e40af;
        }
        
        /* Фильтры */
        .filters {
            background: var(--card-bg);
            padding: 1.5rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            border: 1px solid var(--border);
        }
        
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        /* Модальные окна */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }
        
        .modal-content {
            background: var(--card-bg);
            border-radius: 12px;
            width: 100%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalAppear 0.3s ease-out;
        }
        
        @keyframes modalAppear {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .modal-header {
            padding: 1.5rem;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-body {
            padding: 1.5rem;
        }
        
        .close-modal {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--text-secondary);
            cursor: pointer;
            padding: 0.25rem;
        }
        
        .close-modal:hover {
            color: var(--text);
        }
        
		/* Дашборд продавца */
		.stats-grid {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
			gap: 1.5rem;
			margin-bottom: 2rem;
		}

		.stat-card {
			background: var(--card-bg);
			border-radius: 12px;
			padding: 1.5rem;
			border: 1px solid var(--border);
			display: flex;
			align-items: center;
			gap: 1rem;
			transition: transform 0.2s, box-shadow 0.2s;
		}

		.stat-card:hover {
			transform: translateY(-4px);
			box-shadow: 0 8px 20px rgba(0,0,0,0.1);
		}

		.stat-icon {
			width: 60px;
			height: 60px;
			border-radius: 12px;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 1.5rem;
			color: white;
			flex-shrink: 0;
		}

		.stat-icon.late {
			background: linear-gradient(135deg, #f59e0b, #d97706);
		}

		.stat-icon.bonus {
			background: linear-gradient(135deg, #10b981, #059669);
		}

		.stat-icon.rating {
			background: linear-gradient(135deg, #8b5cf6, #7c3aed);
		}

		.stat-icon.sales {
			background: linear-gradient(135deg, #3b82f6, #2563eb);
		}

		.stat-info {
			flex: 1;
		}

		.stat-info h3 {
			font-size: 0.875rem;
			font-weight: 500;
			color: var(--text-secondary);
			margin-bottom: 0.5rem;
		}

		.stat-value {
			font-size: 1.75rem;
			font-weight: 700;
			margin-bottom: 0.25rem;
		}

		.stat-change {
			font-size: 1rem;
			font-weight: 500;
		}

		.stat-change.positive {
			color: #059669;
		}
		
        /* Уведомления */
        .notification {
            position: fixed;
            top: 1rem;
            right: 1rem;
            background: var(--card-bg);
            border-radius: 8px;
            padding: 1rem 1.5rem;
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            z-index: 1001;
            animation: slideIn 0.3s ease-out;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .notification.success {
            border-left: 4px solid var(--success);
        }
        
        .notification.error {
            border-left: 4px solid var(--error);
        }
        
        .notification-icon {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            flex-shrink: 0;
        }
        
        .notification.success .notification-icon {
            background: var(--success);
        }
        
        .notification.error .notification-icon {
            background: var(--error);
        }
        
                       /* Адаптивность */
        @media (max-width: 1024px) {
            .sidebar {
                width: 250px;
            }
            
            .main {
                margin-left: 250px;
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main {
                margin-left: 0;
            }
            
            .container {
                flex-direction: column;
            }
            
            .report-form {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            /* Для мобильных устройств - показываем мобильную версию */
            .store-buttons-mobile {
                display: flex !important;
                flex-wrap: wrap !important;
                gap: 0.5rem !important;
                justify-content: center !important;
            }
            
            .store-buttons-desktop {
                display: none !important;
            }
        }
        
        @media (min-width: 769px) {
            /* Для десктопа - показываем десктопную версию */
            .store-buttons-mobile {
                display: none !important;
            }
            
            .store-buttons-desktop {
                display: flex !important;
                flex-wrap: nowrap !important;
                gap: 0.5rem !important;
                justify-content: center !important;
                overflow-x: auto !important;
                padding-bottom: 0.5rem !important;
            }
        }
		.btn-warning {
			background: var(--warning);
			color: white;
		}

		.btn-warning:hover {
			background: #d97706;
		}

		.btn-success {
			background: var(--success);
			color: white;
		}

		.btn-success:hover {
			background: #059669;
		}
		
		.stat-change.warning {
			color: var(--warning);
		}

		.stat-change.negative {
			color: var(--error);
		}

		.stat-change.neutral {
			color: var(--text-secondary);
		}
		
		/* Стили для таблицы просрочки */
		.expired-section-header {
			background: #f8fafc !important;
		}

		.expired-section-header td {
			padding: 1rem !important;
			font-weight: 600 !important;
			border-bottom: 2px solid var(--border) !important;
		}

		.expired-row {
			background: #fee2e2 !important;
			border-left: 3px solid var(--error) !important;
		}

		.expiring-soon-row {
			background: #fef3c7 !important;
		}

		.expiring-month-row {
			background: #dbeafe !important;
		}

		/* Анимация для просроченных товаров */
		@keyframes pulseWarning {
			0% { opacity: 1; }
			50% { opacity: 0.8; }
			100% { opacity: 1; }
		}

		.expired-row td:first-child {
			animation: pulseWarning 2s infinite;
		}
		/* Hover для строк таблицы просрочки */
		#expiredProductsTableBody tr {
			transition: background-color 0.2s ease;
			cursor: pointer;
		}

		#expiredProductsTableBody tr:hover {
			background-color: #e2e8f0 !important;
		}
		/* Фото сотрудника */
		.user-photo {
			width: 40px;
			height: 40px;
			border-radius: 50%;
			object-fit: cover;
			background: linear-gradient(135deg, var(--primary), var(--accent));
			display: flex;
			align-items: center;
			justify-content: center;
			font-weight: 600;
			color: white;
			font-size: 1rem;
		}

		.user-photo-img {
			width: 100%;
			height: 100%;
			border-radius: 50%;
			object-fit: cover;
		}

		.user-photo-placeholder {
			width: 100%;
			height: 100%;
			border-radius: 50%;
			display: flex;
			align-items: center;
			justify-content: center;
			background: linear-gradient(135deg, var(--primary), var(--accent));
			color: white;
			font-weight: 600;
			font-size: 1rem;
		}
    </style>
</head>
<body>
    <?php if (!$user): ?>
        <!-- Страница авторизации -->
		<div class="auth-container">
			<div class="auth-card">
				<div class="auth-header">
					<div class="auth-icon">
						<i class="fas fa-store"></i>
					</div>
					<h1 class="auth-title">Пивляндия</h1>
					<p class="auth-subtitle">Вход в систему</p>
				</div>
				
				<?php if (isset($error)): ?>
					<div class="alert alert-error">
						<?php echo htmlspecialchars($error); ?>
					</div>
				<?php endif; ?>
				
				<form method="POST" autocomplete="off">
					<input type="hidden" name="action" value="login">
					<div class="form-group">
						<label class="form-label" for="phone">Номер телефона</label>
						<input 
							type="tel" 
							id="phone" 
							name="phone" 
							class="form-input"
							placeholder="+7 (___) ___-__-__"
							required
							autocomplete="off"
						>
					</div>
					
					<div class="form-group">
						<label class="form-label" for="password">Пароль</label>
						<input type="password" id="password" name="password" class="form-input" placeholder="Введите пароль" required autocomplete="off">
					</div>
					
					<button type="submit" class="btn">
						<i class="fas fa-sign-in-alt"></i> Войти
					</button>
				</form>
			</div>
		</div>

		<script>
		document.addEventListener('DOMContentLoaded', function() {
			const monthNames = {
				1: 'Январь', 2: 'Февраль', 3: 'Март', 4: 'Апрель',
				5: 'Май', 6: 'Июнь', 7: 'Июль', 8: 'Август',
				9: 'Сентябрь', 10: 'Октябрь', 11: 'Ноябрь', 12: 'Декабрь'
			};
			const phoneInput = document.getElementById('phone');
			
			phoneInput.addEventListener('input', function(e) {
				let value = phoneInput.value.replace(/\D/g, ''); // Удаляем все нецифры
				
				// Если первая цифра 8, меняем на 7
				if (value.startsWith('8')) {
					value = '7' + value.substring(1);
				}
				// Если первая цифра 9 и всего 10 цифр, добавляем 7 в начало
				else if (value.startsWith('9') && value.length === 10) {
					value = '7' + value;
				}
				// Если номер начинается не с 7 и не с 8, но есть 10 цифр, добавляем 7
				else if (!value.startsWith('7') && value.length === 10) {
					value = '7' + value;
				}
				
				// Ограничиваем длину до 11 цифр (7XXXXXXXXXX)
				value = value.substring(0, 11);
				
				// Форматируем номер
				if (value.length > 0) {
					let formatted = '+7';
					
					if (value.startsWith('7')) {
						value = value.substring(1); // Убираем первую 7 для форматирования
					}
					
					// Добавляем оставшиеся цифры с форматированием
					if (value.length > 0) {
						formatted += ' (' + value.substring(0, 3);
					}
					if (value.length > 3) {
						formatted += ') ' + value.substring(3, 6);
					}
					if (value.length > 6) {
						formatted += '-' + value.substring(6, 8);
					}
					if (value.length > 8) {
						formatted += '-' + value.substring(8, 10);
					}
					
					phoneInput.value = formatted;
				} else {
					phoneInput.value = '';
				}
			});
			
			// При фокусе - ставим курсор в конец
			phoneInput.addEventListener('focus', function() {
				setTimeout(() => {
					phoneInput.setSelectionRange(phoneInput.value.length, phoneInput.value.length);
				}, 0);
			});
			
			// При отправке формы оставляем только цифры
			phoneInput.closest('form').addEventListener('submit', function(e) {
				let cleanPhone = phoneInput.value.replace(/\D/g, '');
				
				// Приводим к формату 7XXXXXXXXXX
				if (cleanPhone.startsWith('8')) {
					cleanPhone = '7' + cleanPhone.substring(1);
				} else if (cleanPhone.startsWith('9') && cleanPhone.length === 10) {
					cleanPhone = '7' + cleanPhone;
				} else if (!cleanPhone.startsWith('7') && cleanPhone.length === 10) {
					cleanPhone = '7' + cleanPhone;
				}
				
				// Обрезаем до 11 цифр
				cleanPhone = cleanPhone.substring(0, 11);
				
				// Записываем очищенное значение обратно в поле
				phoneInput.value = cleanPhone;
			});
		});
		</script>
    <?php else: ?>
        <!-- Основной интерфейс -->
        <div class="container">
            <!-- Sidebar -->
            <div class="sidebar">
                <div class="logo">
                    <div class="logo-icon">
                        <img src="logo.png" alt="Пивляндия" style="width: 100%; height: 100%; object-fit: cover;">
                    </div>
                    <div class="logo-text">
                        <h1 style="font-family: 'AngryBirds', sans-serif; font-weight: normal;">Пивляндия</h1>
                    </div>
                </div>
                
                <div class="user-info" style="flex-direction: column; text-align: center;">
				<div class="user-avatar" style="width: 120px; height: 120px; margin: 0 auto;">
					 <?php 
					$photoPath = 'employees/' . $user['id'] . '.jpg';
					if (file_exists($photoPath)): ?>
						<img src="<?php echo $photoPath; ?>" class="user-photo-img" alt="Фото" style="width: 100%; height: 100%; object-fit: cover;">
					<?php else: ?>
						<div class="user-photo-placeholder" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 2rem;">
							<?php echo strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1)); ?>
						</div>
					<?php endif; ?>
				</div>
				<div class="user-details" style="margin-top: 0.75rem;">
					<h3><?php echo htmlspecialchars($user['last_name'] . ' ' . $user['first_name']); ?></h3>
					<p><?php 
						$roleNames = [
							'employee' => 'Продавец',
							'manager' => 'Офис-менеджер',
							'deputy' => 'Заместитель',
							'admin' => 'Верховное божество'
						];
						echo htmlspecialchars($roleNames[$user['role']] . ' • ' . $user['store']);
					?></p>
				</div>
			</div>
                
                <div class="nav">
					<a href="#" class="nav-item active" onclick="showSection('dashboard')">
						<i class="fas fa-tachometer-alt"></i>
						<span>Дашборд</span>
					</a>
					<a href="#" class="nav-item" onclick="showSection('daily-report')">
						<i class="fas fa-clipboard-check"></i>
						<span>Ежедневный отчёт</span>
					</a>
					<!--a href="#" class="nav-item" onclick="showSection('sovet')"> <!-- Сделать страницу -->
						<!--i class="fas fa-clipboard-check"></i>
						<span>Советы</span>
					</a-->
					
                    
                    <?php if (checkAccess($user, 'manager')): ?>
                        <a href="#" class="nav-item" onclick="showSection('employees')">
                            <i class="fas fa-users"></i>
                            <span>Сотрудники</span>
                        </a>
                        <!--a href="#" class="nav-item" onclick="showSection('all-reports')">
                            <i class="fas fa-database"></i>
                            <span>Все отчёты</span>
                        </a-->
                    <?php endif; ?>
                    <?php if (checkAccess($user, 'manager')): ?>
                        <a href="nds.php" class="nav-item" target="_blank" onclick="showSection('employees')">
                            <i class="fas fa-file-invoice"></i>
                            <span>НДС</span>
                        </a>
                    <?php endif; ?>
					<?php if (checkAccess($user, 'manager')): ?>
						<a href="#" class="nav-item" onclick="showSection('lateness')">
							<i class="fas fa-clock"></i>
							<span>Опоздания</span>
						</a>
					<?php endif; ?>
					<?php if (checkAccess($user, 'manager')): ?>
						<a href="/beer_sales/" target="_blank" class="nav-item">
							<i class="fas fa-beer"></i>
							<span>Контроль разлива</span>
						</a>
					<?php endif; ?>
					<?php if (checkAccess($user, 'manager')): ?>
						<a href="zakaz.php" target="_blank" class="nav-item">
							<i class="fas fa-clipboard-list"></i>
							<span>Заявки</span>
						</a>
					<?php endif; ?>
						<a href="#" class="nav-item" onclick="showSection('expired-products')">
							<i class="fas fa-clock"></i>
							<span>Просрочка</span>
						</a>
						<a href="#" class="nav-item" onclick="showSection('pet-order')">
							<i class="fas fa-box"></i>
							<span>ПЭТ заявка</span>
						</a>
						<?php if ($user && $user['id'] == 5): ?>
							<a href="incas.php" target="_blank" class="nav-item">
								<i class="fas fa-money-bill-wave"></i>
								<span>Инкассация</span>
							</a>
						<?php endif; ?>
						<?php if ($user && $user['id'] == 5): ?>
							<a href="saledate.php" class="nav-item">
								<i class="fas fa-chart-pie"></i>
								<span>Sale Date</span>
							</a>
						<?php endif; ?>
                </div>
                
                <div class="logout">
                    <form method="POST" autocomplete="off">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn btn-secondary">
                            <i class="fas fa-sign-out-alt"></i> Выйти
                        </button>
                    </form>
                </div>
            </div>
            
            <!-- Main Content -->
            <div class="main" id="main-content">
                <!-- Контент будет загружаться JavaScript -->
            </div>
        </div>
        
        <!-- Модальное окно добавления сотрудника -->
        <div class="modal" id="addEmployeeModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Добавить сотрудника</h3>
                    <button class="close-modal" onclick="closeModal('addEmployeeModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="addEmployeeForm" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="add_employee">
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Фамилия</label>
                                <input type="text" name="last_name" class="form-input" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Имя</label>
                                <input type="text" name="first_name" class="form-input" required>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Телефон</label>
                                <input type="tel" name="phone" class="form-input" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Пароль</label>
                                <input type="password" name="password" class="form-input" required>
                            </div>
							<div class="form-group">
								<label class="form-label">Фото сотрудника</label>
								<input type="file" name="employee_photo" class="form-input" accept="image/jpeg,image/png">
							</div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Магазин</label>
                                <select name="store" class="form-input" required>
                                    <?php foreach ($stores as $store): ?>
                                        <option value="<?php echo htmlspecialchars($store); ?>"><?php echo htmlspecialchars($store); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
							<input type="hidden" name="additional_store" value="">
							<input type="hidden" name="additional_store_2" value="">
                            <div class="form-group">
                                <label class="form-label">Роль</label>
                                <select name="role" class="form-input" required>
                                    <option value="employee">Продавец</option>
                                    <?php if (checkAccess($user, 'deputy')): ?>
                                        <option value="manager">Офис-менеджер</option>
                                    <?php endif; ?>
                                    <?php if (checkAccess($user, 'admin')): ?>
                                        <option value="deputy">Заместитель директора</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">Добавить</button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('addEmployeeModal')">Отмена</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Модальное окно редактирования отчёта -->
        <div class="modal" id="editReportModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3>Редактировать отчёт</h3>
                    <button class="close-modal" onclick="closeModal('editReportModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="editReportForm">
                        <input type="hidden" name="action" value="edit_report_admin">
                        <input type="hidden" name="report_id" id="editReportId">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Сотрудник</label>
                                <select name="employee_id" id="editEmployeeId" class="form-input" required>
                                    <?php
                                    $stmt = $pdo->query("SELECT id, last_name, first_name FROM employees WHERE is_active = TRUE ORDER BY last_name");
                                    while ($emp = $stmt->fetch()): ?>
                                        <option value="<?php echo $emp['id']; ?>">
                                            <?php echo htmlspecialchars($emp['last_name'] . ' ' . $emp['first_name']); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Магазин</label>
                                <select name="store" id="editStore" class="form-input" required>
                                    <?php foreach ($stores as $store): ?>
                                        <option value="<?php echo htmlspecialchars($store); ?>"><?php echo htmlspecialchars($store); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Дата отчёта</label>
                            <input type="date" name="report_date" id="editReportDate" class="form-input" required>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">Сохранить</button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('editReportModal')">Отмена</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
		
		<!-- Модальное окно полного редактирования отчёта -->
		<div class="modal" id="editFullReportModal">
			<div class="modal-content" style="max-width: 1800px;">
				<div class="modal-header">
					<h3>Редактировать отчёт (все данные)</h3>
					<button class="close-modal" onclick="closeModal('editFullReportModal')">&times;</button>
				</div>
				<div class="modal-body">
					<form method="POST" id="editFullReportForm">
						<input type="hidden" name="action" value="edit_report_admin">
						<input type="hidden" name="report_id" id="editFullReportId">
						
						<div class="form-row">
							<div class="form-group">
								<label class="form-label">Сотрудник</label>
								<select name="employee_id" id="editFullEmployeeId" class="form-input" required>
									<?php
									$stmt = $pdo->query("SELECT id, last_name, first_name FROM employees WHERE is_active = TRUE ORDER BY last_name");
									while ($emp = $stmt->fetch()): ?>
										<option value="<?php echo $emp['id']; ?>">
											<?php echo htmlspecialchars($emp['last_name'] . ' ' . $emp['first_name']); ?>
										</option>
									<?php endwhile; ?>
								</select>
							</div>
							<div class="form-group">
								<label class="form-label">Магазин</label>
								<select name="store" id="editFullStore" class="form-input" required>
									<?php foreach ($stores as $store): ?>
										<option value="<?php echo htmlspecialchars($store); ?>"><?php echo htmlspecialchars($store); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="form-group">
								<label class="form-label">Дата отчёта</label>
								<input type="date" name="report_date" id="editFullReportDate" class="form-input" required>
							</div>
						</div>
						
						<div class="report-form" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1rem;">
							<div class="form-section">
								<h3><i class="fas fa-cash-register"></i> Касса</h3>
								<div class="form-group">
									<label class="form-label">Касса Начало смены (₽)</label>
									<input type="number" name="cash_start" id="editFullCashStart" class="form-input" required min="0" step="1">
								</div>
								<div class="form-group">
									<label class="form-label">Касса Конец смены (₽)</label>
									<input type="number" name="cash_end" id="editFullCashEnd" class="form-input" required min="0" step="1">
								</div>
								<div class="form-section">
									<h3><i class="fas fa-wine-bottle"></i> Баллоны: Углекислота</h3>
									<div class="form-group">
										<label class="form-label">Полный</label>
										<input type="number" name="co2_full" id="editFullCo2Full" class="form-input" required min="0" step="1">
									</div>
									<div class="form-group">
										<label class="form-label">Пустой</label>
										<input type="number" name="co2_empty" id="editFullCo2Empty" class="form-input" required min="0" step="1">
									</div>
								</div>
								<div class="form-section">
									<h3><i class="fas fa-wine-bottle"></i> Баллоны: Азот</h3>
									<div class="form-group">
										<label class="form-label">Полный</label>
										<input type="number" name="nitrogen_full" id="editFullNitrogenFull" class="form-input" required min="0" step="1">
									</div>
									<div class="form-group">
										<label class="form-label">Пустой</label>
										<input type="number" name="nitrogen_empty" id="editFullNitrogenEmpty" class="form-input" required min="0" step="1">
									</div>
								</div>
							</div>
							
							<div class="form-section">
								<h3><i class="fas fa-shopping-cart"></i> Закупка</h3>
								<div class="form-group">
									<label class="form-label">Сумма закупки (₽)</label>
									<input type="number" name="purchase" id="editFullPurchase" class="form-input" min="0" step="1">
								</div>
								<div class="form-group">
									<label class="form-label">Комментарий к закупке</label>
									<textarea name="purchase_comment" id="editFullPurchaseComment" class="form-input" rows="3"></textarea>
								</div>
							</div>
							
							<div class="form-section">
								<h3><i class="fas fa-money-bill-wave"></i> Расходы и доходы</h3>
								<div class="form-group">
									<label class="form-label">Расход (₽)</label>
									<input type="number" name="expense" id="editFullExpense" class="form-input" min="0" step="1">
								</div>
								<div class="form-group">
									<label class="form-label">Комментарий к расходу</label>
									<textarea name="expense_comment" id="editFullExpenseComment" class="form-input" rows="3"></textarea>
								</div>
								<div class="form-group">
									<label class="form-label">Приход (₽)</label>
									<input type="number" name="income" id="editFullIncome" class="form-input" min="0" step="1">
								</div>
							</div>
							
							<div class="form-section">
								<h3><i class="fas fa-chart-line"></i> Финансовые показатели</h3>
								<div class="form-group">
									<label class="form-label">Инкассация (₽)</label>
									<input type="number" name="encashment" id="editFullEncashment" class="form-input" min="0" step="1">
								</div>
								<div class="form-group">
									<label class="form-label">Выручка (₽)</label>
									<input type="number" name="revenue" id="editFullRevenue" class="form-input" required min="0" step="1">
								</div>
								<div class="form-group">
									<label class="form-label">Безналичные (₽)</label>
									<input type="number" name="cashless" id="editFullCashless" class="form-input" required min="0" step="1">
								</div>
							</div>
						</div>
						
						<div class="form-actions">
							<button type="submit" class="btn btn-success">Сохранить</button>
							<button type="button" class="btn btn-secondary" onclick="closeModal('editFullReportModal')">Отмена</button>
						</div>
					</form>
				</div>
			</div>
		</div>
                <!-- Модальное окно редактирования опоздания -->
        <div class="modal" id="editLateModal">
            <div class="modal-content" style="max-width: 600px;">
                <div class="modal-header">
                    <h3>Редактировать запись об опоздании</h3>
                    <button class="close-modal" onclick="closeModal('editLateModal')">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST" id="editLateForm">
                        <input type="hidden" name="action" value="edit_late_record">
                        <input type="hidden" name="record_id" id="editLateId">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Магазин</label>
                                <select name="store" id="editLateStore" class="form-input" required>
                                    <option value="">Выберите магазин</option>
                                    <?php
                                    try {
                                        $stmt = $pdo->query("SELECT name FROM stores WHERE is_active = 1 AND name != 'Офис' ORDER BY name");
                                        $stores = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                        
                                        foreach ($stores as $store) {
                                            echo '<option value="' . htmlspecialchars($store['name']) . '">' . htmlspecialchars($store['name']) . '</option>';
                                        }
                                    } catch(PDOException $e) {
                                        $static_stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
                                        foreach ($static_stores as $store) {
                                            echo '<option value="' . htmlspecialchars($store) . '">' . htmlspecialchars($store) . '</option>';
                                        }
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Сотрудник</label>
                                <select name="employee_id" id="editLateEmployee" class="form-input" required>
                                    <option value="">Выберите сотрудника</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Дата работы</label>
                                <input type="date" name="work_date" id="editLateWorkDate" class="form-input" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Время прихода</label>
                                <input type="time" name="arrival_time" id="editLateArrivalTime" class="form-input" required>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Время ухода</label>
                                <input type="time" name="departure_time" id="editLateDepartureTime" class="form-input">
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">Причина опоздания</label>
                                <textarea name="late_reason" id="editLateReason" class="form-input" rows="3" placeholder="Укажите причину опоздания"></textarea>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label" style="display: flex; align-items: center; gap: 0.5rem;">
                                    <input type="checkbox" name="is_excused" id="editLateExcused" value="1">
                                    Уважительная причина
                                </label>
                            </div>
                        </div>
                        
                        <div class="form-actions">
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save"></i> Сохранить изменения
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="closeModal('editLateModal')">
                                Отмена
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <!-- Уведомления -->
        <?php if (isset($message)): ?>
            <div class="notification success">
                <div class="notification-icon">
                    <i class="fas fa-check"></i>
                </div>
                <div><?php echo htmlspecialchars($message); ?></div>
            </div>
            <script>
                setTimeout(() => document.querySelector('.notification').remove(), 3000);
            </script>
        <?php endif; ?>
    <?php endif; ?>
    
        <script>
        const monthNames = {
            1: 'Январь', 2: 'Февраль', 3: 'Март', 4: 'Апрель',
            5: 'Май', 6: 'Июнь', 7: 'Июль', 8: 'Август',
            9: 'Сентябрь', 10: 'Октябрь', 11: 'Ноябрь', 12: 'Декабрь'
        };

        // Показать раздел
        function showSection(section) {
			const navItems = document.querySelectorAll('.nav-item');
			navItems.forEach(item => item.classList.remove('active'));
			event.currentTarget.classList.add('active');
			
			const mainContent = document.getElementById('main-content');
			
			if (section === 'dashboard') {
				loadDashboard();
			} else if (section === 'daily-report') {
				loadDailyReport();
			} else if (section === 'employees' && <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>) {
				loadEmployees();
			} else if (section === 'all-reports' && <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>) {
				loadAllReports();
			}else if (section === 'lateness' && <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>) {
				loadLateness();
			}else if (section === 'expired-products') {
				loadExpiredProducts();
			}else if (section === 'pet-order') {
				loadPetOrder();
			}
		}
        
        // Загрузить форму ежедневного отчёта
        // Загрузить форму ежедневного отчёта
// Загрузить форму ежедневного отчёта
function loadDailyReport() {
    const mainContent = document.getElementById('main-content');
    const today = new Date().toISOString().split('T')[0];
    
    // Отображаем сообщение о загрузке
    mainContent.innerHTML = `
        <div style="text-align: center; padding: 2rem;">
            <i class="fas fa-spinner fa-spin fa-2x"></i>
            <p>Загрузка формы...</p>
        </div>
    `;
    
    // Проверяем, есть ли уже отчёт за сегодня
    fetch('ajax.php?action=check_today_report')
        .then(response => {
            if (!response.ok) {
                throw new Error('Ошибка сети');
            }
            return response.json();
        })
        .then(data => {
            let formHtml = '';
            
            // Проверяем, получены ли данные
            if (!data || data.error) {
                throw new Error(data?.error || 'Ошибка получения данных');
            }
            
                        if (data.exists) {
							const today = new Date().toISOString().split('T')[0];
							const isToday = data.report_date === today;
							
							if (isToday) {
								// Если отчёт за сегодня уже существует, показываем сообщение
								formHtml = `
									<div class="header">
										<h1>Ежедневный отчёт</h1>
										<p>${data.report_date} - отчёт уже отправлен</p>
									</div>
									
									<div class="card">
										<div style="text-align: center; padding: 2rem;">
											<div style="width: 60px; height: 60px; background: var(--success); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
												<i class="fas fa-check" style="font-size: 1.5rem; color: white;"></i>
											</div>
											<h3 style="color: var(--success); margin-bottom: 0.5rem;">Сегодняшний отчёт уже отправлен</h3>
											<p style="color: var(--text-secondary); margin-bottom: 1rem;">
												Вы можете просмотреть или отредактировать отправленный отчёт
											</p>
											<div style="background: var(--bg); padding: 1rem; border-radius: 8px; margin-bottom: 1.5rem;">
												<div><strong>Дата:</strong> ${data.report_date}</div>
												<div><strong>Магазин:</strong> ${data.store}</div>
												<div><strong>Выручка:</strong> ${data.revenue} ₽</div>
											</div>
											<button class="btn btn-secondary" onclick="loadDailyReport()">
												<i class="fas fa-redo"></i> Обновить
											</button>
										</div>
									</div>
								`;
							} else {
								// Редактирование существующего отчёта (не сегодняшнего)
								formHtml = `
									<div class="header">
										<h1>Редактирование отчёта</h1>
										<p>Отчёт за ${data.report_date}</p>
									</div>
									
									<div class="card">
										<h2 class="card-title"><i class="fas fa-edit"></i> Редактировать отчёт</h2>
										<form method="POST" id="reportForm">
											<input type="hidden" name="action" value="save_report">
											<input type="hidden" name="report_id" value="${data.id}">
											
											<div class="form-row">
												<div class="form-group">
													<label class="form-label">Дата отчёта</label>
													<input type="date" name="report_date" value="${data.report_date}" class="form-input" required>
												</div>
												<div class="form-group">
													<label class="form-label">Магазин</label>
													<select name="store" class="form-input" required>
														${data.stores.map(store => `
															<option value="${store}" ${store === data.store ? 'selected' : ''}>${store}</option>
														`).join('')}
													</select>
												</div>
											</div>
											
											<div class="report-form">
												<div class="form-section">
													<h3><i class="fas fa-cash-register"></i> Касса</h3>
													<div class="form-group">
														<label class="form-label">Касса Начало смены (₽)</label>
														<input type="number" name="cash_start" value="${data.cash_start}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Касса Конец смены (₽)</label>
														<input type="number" name="cash_end" value="${data.cash_end}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Баллоны: Углекислота</label>
														<div style="display: flex; gap: 1rem;">
															<div style="flex: 1;">
																<label class="form-label" style="font-size: 0.8rem;">Полный</label>
																<input type="number" name="co2_full" class="form-input" required min="0" step="1" value="${data.co2_full || 0}">
															</div>
															<div style="flex: 1;">
																<label class="form-label" style="font-size: 0.8rem;">Пустой</label>
																<input type="number" name="co2_empty" class="form-input" required min="0" step="1" value="${data.co2_empty || 0}">
															</div>
														</div>
													</div>
													<div class="form-group">
														<label class="form-label">Баллоны: Азот</label>
														<div style="display: flex; gap: 1rem;">
															<div style="flex: 1;">
																<label class="form-label" style="font-size: 0.8rem;">Полный</label>
																<input type="number" name="nitrogen_full" class="form-input" required min="0" step="1" value="${data.nitrogen_full || 0}">
															</div>
															<div style="flex: 1;">
																<label class="form-label" style="font-size: 0.8rem;">Пустой</label>
																<input type="number" name="nitrogen_empty" class="form-input" required min="0" step="1" value="${data.nitrogen_empty || 0}">
															</div>
														</div>
													</div>
												</div>
												
												<div class="form-section">
													<h3><i class="fas fa-shopping-cart"></i> Закупка</h3>
													<div class="form-group">
														<label class="form-label">Сумма закупки (₽)</label>
														<input type="number" name="purchase" value="${data.purchase}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Комментарий к закупке</label>
														<textarea name="purchase_comment" class="form-input" rows="3">${data.purchase_comment || ''}</textarea>
													</div>
												</div>
												
												<div class="form-section">
													<h3><i class="fas fa-money-bill-wave"></i> Расходы и доходы</h3>
													<div class="form-group">
														<label class="form-label">Расход (₽)</label>
														<input type="number" name="expense" value="${data.expense}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Комментарий к расходу</label>
														<textarea name="expense_comment" class="form-input" rows="3">${data.expense_comment || ''}</textarea>
													</div>
													<div class="form-group">
														<label class="form-label">Приход (₽)</label>
														<input type="number" name="income" value="${data.income}" class="form-input" required min="0" step="1">
													</div>
												</div>
												
												<div class="form-section">
													<h3><i class="fas fa-chart-line"></i> Финансовые показатели</h3>
													<div class="form-group">
														<label class="form-label">Инкассация (₽)</label>
														<input type="number" name="encashment" value="${data.encashment}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Выручка (₽)</label>
														<input type="number" name="revenue" value="${data.revenue}" class="form-input" required min="0" step="1">
													</div>
													<div class="form-group">
														<label class="form-label">Безналичные (₽)</label>
														<input type="number" name="cashless" value="${data.cashless}" class="form-input" required min="0" step="1">
													</div>
												</div>
											</div>
											
											<div class="form-actions">
												<button type="submit" class="btn btn-success">
													<i class="fas fa-save"></i> Сохранить изменения
												</button>
											</div>
										</form>
									</div>
								`;
							}
							
                        } else {
						// Создание нового отчёта
						formHtml = `
							<div class="header">
								<h1>Ежедневный отчёт</h1>
								<p>Заполните отчёт за сегодняшний день</p>
							</div>
							
							<div class="card">
                        <h2 class="card-title"><i class="fas fa-clipboard-check"></i> Новый отчёт</h2>
                        <form method="POST" id="reportForm">
                            <input type="hidden" name="action" value="save_report">
                            
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Дата отчёта</label>
                                    <input type="date" name="report_date" value="${today}" class="form-input" required style="direction: rtl;">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Магазин</label>
                                    <select name="store" class="form-input" required>
                                        ${data.stores.map(store => `
                                            <option value="${store}" ${store === data.user_store ? 'selected' : ''}>${store}</option>
                                        `).join('')}
                                    </select>
                                </div>
							<?php if ($user && checkAccess($user, 'manager')): ?>
								<div class="form-group">
									<label class="form-label">Сотрудник</label>
									<select name="employee_id" id="reportEmployee" class="form-input" required>
										<option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['last_name'] . ' ' . $user['first_name']); ?> (я)</option>
										<?php
										if (checkAccess($user, 'manager')) {
											$stmt = $pdo->query("SELECT id, last_name, first_name FROM employees WHERE is_active = TRUE AND id != " . $user['id'] . " ORDER BY last_name");
											while ($emp = $stmt->fetch()) {
												echo '<option value="' . $emp['id'] . '">' . htmlspecialchars($emp['last_name'] . ' ' . $emp['first_name']) . '</option>';
											}
										}
										?>
									</select>
								</div>
							<?php else: ?>
								<input type="hidden" name="employee_id" value="<?php echo $user['id']; ?>">
							<?php endif; ?>
                            </div>
                            <div class="report-form">
                                <div class="form-section">
                                    <h3><i class="fas fa-cash-register"></i> Касса</h3>
                                    <div class="form-group">
                                        <label class="form-label">Касса Начало смены (₽)</label>
                                        <input type="number" name="cash_start" class="form-input" required min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Касса Конец смены (₽)</label>
                                        <input type="number" name="cash_end" class="form-input" required min="0" step="1" placeholder="0">
                                    </div>
									<div class="form-group">
										<label class="form-label">Баллоны: Углекислота</label>
										<div style="display: flex; gap: 1rem;">
											<div style="flex: 1;">
												<label class="form-label" style="font-size: 0.8rem;">Полный</label>
												<input type="number" name="co2_full" class="form-input" required min="0" step="1" placeholder="">
											</div>
											<div style="flex: 1;">
												<label class="form-label" style="font-size: 0.8rem;">Пустой</label>
												<input type="number" name="co2_empty" class="form-input" required min="0" step="1" placeholder="">
											</div>
										</div>
									</div>
									<div class="form-group">
										<label class="form-label">Баллоны: Азот</label>
										<div style="display: flex; gap: 1rem;">
											<div style="flex: 1;">
												<label class="form-label" style="font-size: 0.8rem;">Полный</label>
												<input type="number" name="nitrogen_full" class="form-input" required min="0" step="1" placeholder="">
											</div>
											<div style="flex: 1;">
												<label class="form-label" style="font-size: 0.8rem;">Пустой</label>
												<input type="number" name="nitrogen_empty" class="form-input" required min="0" step="1" placeholder="">
											</div>
										</div>
									</div>
                                </div>
                                
                                <div class="form-section">
                                    <h3><i class="fas fa-shopping-cart"></i> Закупка</h3>
                                    <div class="form-group">
                                        <label class="form-label">Сумма закупки (₽)</label>
                                        <input type="number" name="purchase" class="form-input"  min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Комментарий к закупке</label>
                                        <textarea name="purchase_comment" class="form-input" rows="3" placeholder="Что было закуплено?"></textarea>
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3><i class="fas fa-money-bill-wave"></i> Расходы и доходы</h3>
                                    <div class="form-group">
                                        <label class="form-label">Расход (₽)</label>
                                        <input type="number" name="expense" class="form-input" min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Комментарий к расходу</label>
                                        <textarea name="expense_comment" class="form-input" rows="3" placeholder="На что был расход?"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Приход (₽)</label>
                                        <input type="number" name="income" class="form-input" min="0" step="1" placeholder="0">
                                    </div>
                                </div>
                                
                                <div class="form-section">
                                    <h3><i class="fas fa-chart-line"></i> Финансовые показатели</h3>
                                    <div class="form-group">
                                        <label class="form-label">Инкассация (₽)</label>
                                        <input type="number" name="encashment" class="form-input" min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Выручка (₽)</label>
                                        <input type="number" name="revenue" class="form-input" required min="0" step="1" placeholder="0">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Безналичные (₽)</label>
                                        <input type="number" name="cashless" class="form-input" required min="0" step="1" placeholder="0">
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-actions">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-paper-plane"></i> Отправить отчёт
                                </button>
                                <!--button type="button" class="btn btn-secondary" onclick="calculateTotals()">
                                    <i class="fas fa-calculator"></i> Рассчитать итоги
                                </button-->
                            </div>
                        </form>
                    </div>
                `;
            }
            
            mainContent.innerHTML = formHtml;
            
            // Добавляем обработчик формы
			const form = document.getElementById('reportForm');
			if (form) {
				form.addEventListener('submit', function(e) {
					e.preventDefault();
					
					// Получаем данные формы для проверки
					const cashStart = parseInt(form.querySelector('[name="cash_start"]')?.value) || 0;
					const cashEnd = parseInt(form.querySelector('[name="cash_end"]')?.value) || 0;
					const purchase = parseInt(form.querySelector('[name="purchase"]')?.value) || 0;
					const expense = parseInt(form.querySelector('[name="expense"]')?.value) || 0;
					const income = parseInt(form.querySelector('[name="income"]')?.value) || 0;
					const encashment = parseInt(form.querySelector('[name="encashment"]')?.value) || 0;
					const revenue = parseInt(form.querySelector('[name="revenue"]')?.value) || 0;
					const cashless = parseInt(form.querySelector('[name="cashless"]')?.value) || 0;
					const co2Full = parseInt(form.querySelector('[name="co2_full"]')?.value) || 0;
					const co2Empty = parseInt(form.querySelector('[name="co2_empty"]')?.value) || 0;
					const nitrogenFull = parseInt(form.querySelector('[name="nitrogen_full"]')?.value) || 0;
					const nitrogenEmpty = parseInt(form.querySelector('[name="nitrogen_empty"]')?.value) || 0;
					const storeName = form.querySelector('[name="store"]')?.value || '';
					const reportDate = form.querySelector('[name="report_date"]')?.value || '';
					
					// Собираем ошибки
					let errors = [];
					
					// Проверка 2: Касса Конец смены должна совпадать с расчетом
					const calculatedCashEnd = cashStart - purchase - expense + income - encashment + revenue - cashless;
					if (cashEnd !== calculatedCashEnd) {
						errors.push(`⚠️ Касса Конец смены (${cashEnd} ₽) не совпадает с расчетом: ${cashStart} - ${purchase} - ${expense} + ${income} - ${encashment} + ${revenue} - ${cashless} = ${calculatedCashEnd} ₽. Разница: ${cashEnd - calculatedCashEnd} ₽`);
					}
					
					// Проверка 3: Баллоны Углекислота (CO2) общее количество должно быть 4
					const co2Total = co2Full + co2Empty;
					if (co2Total !== 4) {
						errors.push(`⚠️ Баллоны Углекислота: общее количество должно быть 4 (сейчас: полных ${co2Full} + пустых ${co2Empty} = ${co2Total}). Если в наличии меньше 4 баллонов, укажите недостающие в поле "Пустой"`);
					}
					
					// Проверка 4: Баллоны Азот общее количество должно быть 2
					const nitrogenTotal = nitrogenFull + nitrogenEmpty;
					if (nitrogenTotal !== 2) {
						errors.push(`⚠️ Баллоны Азот: общее количество должно быть 2 (сейчас: полных ${nitrogenFull} + пустых ${nitrogenEmpty} = ${nitrogenTotal}). Если в наличии меньше 2 баллонов, укажите недостающие в поле "Пустой"`);
					}
					
					// Функция для проверки и отображения модального окна
function showConfirmModal(errorsList) {
    if (errorsList.length > 0) {
        let errorsListHtml = '';
        errorsList.forEach((error, index) => {
            errorsListHtml += `
                <div style="background: #fef3c7; border-left: 4px solid #f59e0b; padding: 0.75rem; margin-bottom: 0.75rem; border-radius: 0 8px 8px 0;">
                    <div style="font-weight: 500; margin-bottom: 0.25rem;">${index + 1}. ${error.replace('⚠️ ', '')}</div>
                </div>
            `;
        });
        
        const modalHtml = `
            <div class="modal" id="reportConfirmModal" style="display: flex;">
                <div class="modal-content" style="max-width: 700px;">
                    <div class="modal-header">
                        <h3><i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i> Найдены ошибки в отчёте</h3>
                        <button class="close-modal" onclick="closeModal('reportConfirmModal')">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div style="margin-bottom: 1.5rem;">
                            ${errorsListHtml}
                        </div>
                        <div style="margin-bottom: 1rem; font-weight: 500; color: var(--text-secondary);">
                            Всё равно отправить отчёт?
                        </div>
                        <div style="display: flex; gap: 1rem;">
                            <button class="btn btn-success" id="confirmReportSubmit">
                                <i class="fas fa-paper-plane"></i> Отправить
                            </button>
                            <button class="btn btn-secondary" onclick="closeModal('reportConfirmModal')">
                                Отмена
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        const existingModal = document.getElementById('reportConfirmModal');
        if (existingModal) existingModal.remove();
        
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        document.getElementById('confirmReportSubmit').addEventListener('click', function() {
            closeModal('reportConfirmModal');
            submitReport();
        });
        
    } else {
        const modalHtml = `
            <div class="modal" id="reportConfirmModal" style="display: flex;">
                <div class="modal-content" style="max-width: 500px;">
                    <div class="modal-header">
                        <h3><i class="fas fa-check-circle" style="color: var(--success);"></i> Подтверждение</h3>
                        <button class="close-modal" onclick="closeModal('reportConfirmModal')">&times;</button>
                    </div>
                    <div class="modal-body">
                        <div style="margin-bottom: 1rem; font-weight: 500; color: var(--text-secondary);">
                            Все данные проверены. Отправить отчёт?
                        </div>
                        <div style="display: flex; gap: 1rem;">
                            <button class="btn btn-success" id="confirmReportSubmit">
                                <i class="fas fa-paper-plane"></i> Отправить
                            </button>
                            <button class="btn btn-secondary" onclick="closeModal('reportConfirmModal')">
                                Отмена
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        const existingModal = document.getElementById('reportConfirmModal');
        if (existingModal) existingModal.remove();
        
        document.body.insertAdjacentHTML('beforeend', modalHtml);
        
        document.getElementById('confirmReportSubmit').addEventListener('click', function() {
            closeModal('reportConfirmModal');
            submitReport();
        });
    }
}

// Функция отправки отчёта
function submitReport() {
    const submitBtn = form.querySelector('button[type="submit"]');
    const originalText = submitBtn.innerHTML;
    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
    submitBtn.disabled = true;
    
    const formData = new FormData(form);
    
    fetch('ajax.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(responseData => {
        if (responseData.success) {
            form.style.display = 'none';
            const formContainer = form.closest('.card');
            const currentTime = new Date().toLocaleTimeString('ru-RU', { 
                hour: '2-digit', 
                minute: '2-digit' 
            });
            
            const successHtml = `
                <div style="text-align: center; padding: 3rem;">
                    <div style="width: 80px; height: 80px; background: #10b981; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem;">
                        <i class="fas fa-check" style="font-size: 2.5rem; color: white;"></i>
                    </div>
                    <h2 style="color: #10b981; margin-bottom: 0.5rem;">Отчёт отправлен!</h2>
                    <p style="color: var(--text-secondary); margin-bottom: 1.5rem;">Отчёт успешно сохранён в системе</p>
                    <div style="background: var(--bg); padding: 1rem; border-radius: 8px; display: inline-block;">
                        <i class="fas fa-clock"></i> Время отправки: ${currentTime}
                    </div>
                    <div style="margin-top: 2rem;">
                        <button class="btn btn-secondary" onclick="loadDailyReport()">
                            <i class="fas fa-redo"></i> Обновить
                        </button>
                    </div>
                </div>
            `;
            
            formContainer.innerHTML += successHtml;
            showNotification(responseData.message, 'success');
        } else {
            showNotification(responseData.error || 'Ошибка сохранения', 'error');
        }
    })
    .catch(error => {
        showNotification('Ошибка при сохранении', 'error');
    })
    .finally(() => {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
    });
}



// Показываем модальное окно
showConfirmModal(errors);
				});
			}
        })
        .catch(error => {
            console.error('Ошибка:', error);
            mainContent.innerHTML = `
                <div class="header">
                    <h1>Ошибка загрузки формы</h1>
                    <p>Не удалось загрузить форму отчёта</p>
                </div>
                <div class="card">
                    <p style="text-align: center; color: var(--error); padding: 1rem;">
                        <i class="fas fa-exclamation-triangle"></i> ${error.message || 'Ошибка соединения с сервером'}
                    </p>
                    <div style="text-align: center;">
                        <button class="btn btn-secondary" onclick="loadDailyReport()">
                            <i class="fas fa-redo"></i> Повторить попытку
                        </button>
                        <button class="btn btn-primary" onclick="window.location.reload()">
                            <i class="fas fa-sync"></i> Обновить страницу
                        </button>
                    </div>
                </div>
            `;
        });
}
/// Загрузить дашборд
function loadDashboard(month = null, year = null) {
    // Восстанавливаем сохранённые фильтры, если параметры не переданы
    if (month === null) month = window.dashboardMonth ?? (new Date().getMonth() + 1);
    if (year === null)  year  = window.dashboardYear  ?? new Date().getFullYear();

    window.dashboardMonth = month;
    window.dashboardYear  = year;
    if (typeof window.dashboardStoreFilter === 'undefined') {
        window.dashboardStoreFilter = '';
    }

    const mainContent = document.getElementById('main-content');
    
    // Отображаем сообщение о загрузке
    mainContent.innerHTML = `
        <div style="text-align: center; padding: 2rem;">
            <i class="fas fa-spinner fa-spin fa-2x"></i>
            <p>Загрузка дашборда...</p>
        </div>
    `;
    
    // Получаем параметры месяца и года
    const currentMonth = month || new Date().getMonth() + 1;
    const currentYear = year || new Date().getFullYear();
    
    // Загружаем данные дашборда
    fetch(`ajax.php?action=get_dashboard_data&month=${currentMonth}&year=${currentYear}`)
        .then(response => {
            if (!response.ok) {
                throw new Error('Ошибка сети');
            }
            return response.json();
        })
        .then(data => {
            if (!data.success || data.error) {
                throw new Error(data?.error || 'Ошибка получения данных');
            }
            
            // Если пользователь - руководитель
            if (data.is_manager) {
                const dashboardData = data.data;
                
                // Форматируем числа для отображения
                const formatNumber = (num) => new Intl.NumberFormat('ru-RU').format(num);
                const formatCurrency = (num) => `${formatNumber(num)}`;
                
                // Генерируем HTML для кнопок магазинов
				let storeButtonsHtml = '';
				if (dashboardData.stores && dashboardData.yesterday_revenue) {
					// Считаем общую выручку за вчера
					let totalYesterdayRevenue = 0;
					
					// Собираем данные о выручке для каждого магазина
					const storeRevenues = [];
					dashboardData.stores.forEach(store => {
						const revenue = dashboardData.yesterday_revenue[store] || 0;
						totalYesterdayRevenue += revenue;
						storeRevenues.push({ store, revenue });
					});
					
					// Находим максимальную и минимальную выручку
					let maxRevenue = 0;
					let minRevenue = Infinity;
					
					storeRevenues.forEach(item => {
						if (item.revenue > maxRevenue) maxRevenue = item.revenue;
						if (item.revenue < minRevenue) minRevenue = item.revenue;
					});
					
					// Количество прошедших дней в месяце минус сегодня
					const today = new Date();
					const daysPassed = today.getDate() - 1;
					const daysInMonth = new Date(dashboardData.current_year, dashboardData.current_month, 0).getDate();
					
					// Получаем выручку за текущий месяц для расчета прогноза
					const monthlyRevenueByStore = {};
					dashboardData.stores.forEach(store => {
						monthlyRevenueByStore[store] = 0;
					});
					
					if (dashboardData.reports && dashboardData.reports.length > 0) {
						dashboardData.reports.forEach(report => {
							const storeName = report.store_name || report.store;
							if (storeName && monthlyRevenueByStore[storeName] !== undefined) {
								monthlyRevenueByStore[storeName] += parseFloat(report.revenue) || 0;
							}
						});
					}
					
					// Генерируем кнопки магазинов
					storeRevenues.forEach(item => {
						const { store, revenue } = item;
						let buttonClass = 'btn-secondary';
						
						// Определяем цвет кнопки в зависимости от выручки
						if (revenue === maxRevenue) {
							buttonClass = 'btn-success'; // Зеленая для максимальной
						} else if (revenue === minRevenue) {
							buttonClass = 'btn-danger'; // Красная для минимальной
						}
						
						// Рассчитываем предполагаемую выручку на конец месяца
						const monthlyRevenue = monthlyRevenueByStore[store] || 0;
						let projectedRevenue = 0;
						if (daysPassed > 0 && monthlyRevenue > 0) {
							const averageDailyRevenue = monthlyRevenue / daysPassed;
							projectedRevenue = Math.round(averageDailyRevenue * daysInMonth);
						}
						
						storeButtonsHtml += `
							<button class="btn store-filter-btn ${buttonClass}" data-store="${store}" onclick="filterByStore('${store}')" style="margin: 0.25rem; display: flex; flex-direction: column; align-items: center; padding: 0.5rem;">
								${store}
								<div style="font-size: 1.5rem; font-weight: bold; margin-top: 0.25rem;">
									${formatCurrency(revenue)}
								</div>
								<div style="font-size: 0.9rem; color: rgba(0,0,0,0.8); margin-top: 0.125rem;">
									(${formatCurrency(projectedRevenue)})
								</div>
							</button>
						`;
					});
						
					// Рассчитываем общую предполагаемую выручку
					let totalProjectedRevenue = 0;
					const totalMonthlyRevenue = Object.values(monthlyRevenueByStore).reduce((a, b) => a + b, 0);
					if (daysPassed > 0 && totalMonthlyRevenue > 0) {
						const averageDailyRevenue = totalMonthlyRevenue / daysPassed;
						totalProjectedRevenue = Math.round(averageDailyRevenue * daysInMonth);
					}
					
					// Добавляем кнопку "Все магазины" с общей выручкой за вчера
					storeButtonsHtml += `
						<button class="btn store-filter-btn btn-primary" data-store="" onclick="filterByStore('')" style="margin: 0.25rem; display: flex; flex-direction: column; align-items: center; padding: 0.5rem;">
							Все магазины
							<div style="font-size: 1.5rem; font-weight: bold; margin-top: 0.25rem;">
								${formatCurrency(totalYesterdayRevenue)}
							</div>
							<div style="font-size: 0.9rem; color: rgba(0,0,0,0.8); margin-top: 0.125rem;">
								(${formatCurrency(totalProjectedRevenue)})
							</div>
						</button>
					`;
				}
                
                // Генерируем HTML для таблицы отчётов со всеми данными
                let reportsHtml = '';
                if (dashboardData.reports && dashboardData.reports.length > 0) {
					// Добавляем функцию форматирования даты
                    const formatDate = (dateString) => {
                        const date = new Date(dateString);
                        const day = date.getDate().toString().padStart(2, '0');
                        const month = (date.getMonth() + 1).toString().padStart(2, '0');
                        const year = date.getFullYear().toString().slice(-2);
                        return `${day}.${month}.${year}`;
                    };
                    dashboardData.reports.forEach(report => {
                        reportsHtml += `
                            <tr>
                                <td style="white-space: nowrap;">${formatDate(report.report_date)}</td>
                                <td>${report.employee_name ? report.employee_name.split(' ')[0] : 'Не указан'}</td>
                                <td>${report.store_name || report.store || 'Не указан'}</td>
                                <td>${formatCurrency(report.cash_start)}</td>
                                <td>${formatCurrency(report.cash_end)}</td>
                                <td>${formatCurrency(report.purchase)}</td>
                                <td>${report.purchase_comment || ''}</td>
                                <td>${formatCurrency(report.expense)}</td>
                                <td>${report.expense_comment || ''}</td>
                                <td>${formatCurrency(report.income)}</td>
                                <td>${formatCurrency(report.encashment)}</td>
                                <td>${formatCurrency(report.revenue)}</td>
                                <td>${formatCurrency(report.cashless)}</td>
                                <td>
                                    <button class="btn btn-secondary" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="editFullReport(${report.id})">
                                        <i class="fas fa-edit"></i>
                                    </button>
								</td>
								<td>
                                    <button class="btn btn-danger" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="deleteReport(${report.id})">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                } else {
                    reportsHtml = `
                        <tr>
                            <td colspan="14" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                                Нет отчётов за ${dashboardData.month_name} ${dashboardData.currentYear}
                            </td>
                        </tr>
                    `;
                }
                
                const dashboardHtml = `
                    <div class="header">
                        <h1>Дашборд руководителя</h1>
                        <p>Отчёты за ${dashboardData.month_name} ${dashboardData.currentYear}</p>
                    </div>
                    
                    <!-- Статистика за месяц -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon sales">
                                <i class="fas fa-chart-line"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Общая выручка</h3>
                                <div class="stat-value">${formatCurrency(dashboardData.summary.total_revenue || 0)}</div>
                                <div class="stat-change positive">
                                    За текущий месяц
                                </div>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon bonus">
                                <i class="fas fa-money-bill-wave"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Инкассация</h3>
                                <div class="stat-value">${formatCurrency(dashboardData.summary.total_encashment || 0)}</div>
                                <div class="stat-change positive">
                                    За текущий месяц
                                </div>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon rating">
                                <i class="fas fa-chart-pie"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Безнал</h3>
                                <div class="stat-value">${formatCurrency(dashboardData.summary.total_cashless || 0)}</div>
                                <div class="stat-change warning">
                                    За текущий месяц
                                </div>
                            </div>
                        </div>
                        
                        <div class="stat-card">
                            <div class="stat-icon late">
                                <i class="fas fa-file-alt"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Количество отчётов</h3>
                                <div class="stat-value">${dashboardData.summary.report_count||0} ${((d)=>`<span style="font-size:0.8rem;color:${(v=(d.summary.report_count||0)/(d.store_count||7))%1?'var(--error)':'var(--text-secondary)'};">(${v%1?v.toFixed(2).replace('.',','):v})</span>`)(dashboardData)}</div>
                                <div class="stat-change positive">
                                    За текущий месяц
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Кнопки магазинов с выручкой вчерашнего дня -->
                    <div class="card">
						<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
							<h2 class="card-title" style="margin: 0;"><i class="fas fa-store"></i> Магазины</h2>
							<button style="width:300px;" class="btn btn-warning" onclick="checkReportErrors()">
								<i class="fas fa-exclamation-triangle"></i> Проверить ошибки
							</button>
						</div>
						<!-- Мобильная версия - с переносом -->
<div class="store-buttons-mobile" style="display: none;">
    ${storeButtonsHtml}
</div>
<!-- Десктоп версия - без переноса -->
<div class="store-buttons-desktop" style="display: none;">
    ${storeButtonsHtml}
</div>
					</div>
                    
                    <!-- Таблица отчётов со всеми данными -->
                    <div class="card">
						<!-- Фильтр по месяцам -->
						<div class="filters" style="margin-bottom: 1.5rem;">
							<h3><i class="fas fa-filter"></i> Фильтр по месяцу</h3>
							<div class="filter-row">
								<div class="form-group">
									<label class="form-label">Месяц</label>
									<select id="filterDashboardMonth" class="form-input">
										<option value="1" ${dashboardData.current_month == 1 ? 'selected' : ''}>Январь</option>
										<option value="2" ${dashboardData.current_month == 2 ? 'selected' : ''}>Февраль</option>
										<option value="3" ${dashboardData.current_month == 3 ? 'selected' : ''}>Март</option>
										<option value="4" ${dashboardData.current_month == 4 ? 'selected' : ''}>Апрель</option>
										<option value="5" ${dashboardData.current_month == 5 ? 'selected' : ''}>Май</option>
										<option value="6" ${dashboardData.current_month == 6 ? 'selected' : ''}>Июнь</option>
										<option value="7" ${dashboardData.current_month == 7 ? 'selected' : ''}>Июль</option>
										<option value="8" ${dashboardData.current_month == 8 ? 'selected' : ''}>Август</option>
										<option value="9" ${dashboardData.current_month == 9 ? 'selected' : ''}>Сентябрь</option>
										<option value="10" ${dashboardData.current_month == 10 ? 'selected' : ''}>Октябрь</option>
										<option value="11" ${dashboardData.current_month == 11 ? 'selected' : ''}>Ноябрь</option>
										<option value="12" ${dashboardData.current_month == 12 ? 'selected' : ''}>Декабрь</option>
									</select>
								</div>
								<div class="form-group">
									<label class="form-label">Год</label>
									<select id="filterDashboardYear" class="form-input">
										${Array.from({length: 5}, (_, i) => {
											const year = new Date().getFullYear() - i;
											return `<option value="${year}" ${dashboardData.current_year == year ? 'selected' : ''}>${year}</option>`;
										}).join('')}
									</select>
								</div>
								<div class="form-group" style="align-self: flex-end; display: flex; flex-wrap: wrap; gap: 0.5rem;">
									<button class="btn btn-primary" onclick="filterDashboardReports()" style="padding: 0.875rem 1.5rem; flex: 1 1 auto;">
										<i class="fas fa-filter"></i> Применить
									</button>
									<button class="btn btn-primary" onclick="resetDashboardFilters()" style="padding: 0.875rem 1.5rem; flex: 1 1 auto;">
										<i class="fas fa-sync"></i> Сбросить
									</button>
								</div>
							</div>
						</div>
                        <h2 class="card-title"><i class="fas fa-table"></i> Отчёты</h2>
                        
                        <div class="table-container">
                            <table>
                                <thead>
                                    <tr>
            <th>Дата</th>
            <th>Сотрудник</th>
            <th>Магазин</th>
            <th>Касса начало</th>
            <th>Касса конец</th>
                        <th>Закупка<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryPurchase">(${formatCurrency(dashboardData.summary.total_purchase || 0)})</span></th>
            <th>Коммент. к закупке</th>
            <th>Расход<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryExpense">(${formatCurrency(dashboardData.summary.total_expense || 0)})</span></th>
            <th>Коммент. к расходу</th>
            <th>Приход<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryIncome">(${formatCurrency(dashboardData.summary.total_income || 0)})</span></th>
            <th>Инкассация<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryEncashment">(${formatCurrency(dashboardData.summary.total_encashment || 0)})</span></th>
            <th>Выручка<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryRevenue">(${formatCurrency(dashboardData.summary.total_revenue || 0)})</span></th>
            <th>Безналичные<br><span style="font-size:0.85rem; font-weight:normal; color:var(--text-secondary);" id="summaryCashless">(${formatCurrency(dashboardData.summary.total_cashless || 0)})</span></th>
            <th colspan="2">Действия</th>
        </tr>
                                </thead>
                                <tbody>
                                    ${reportsHtml}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Дополнительная статистика -->
                    <div class="card">
                        <h2 class="card-title"><i class="fas fa-chart-bar"></i> Сводная статистика</h2>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--primary);">${dashboardData.active_employees || 0}</div>
                                <div style="color: var(--text-secondary);">Активных сотрудников</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--success);">${formatCurrency(dashboardData.summary.total_purchase || 0)}</div>
                                <div style="color: var(--text-secondary);">Общая закупка</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--warning);">${formatCurrency(dashboardData.summary.total_encashment || 0)}</div>
                                <div style="color: var(--text-secondary);">Общая инкассация</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--accent);">${dashboardData.summary.report_count || 0}</div>
                                <div style="color: var(--text-secondary);">Всего отчётов</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Кнопки действий -->
					<div style="display: flex; gap: 1rem; margin-top: 1rem;">
						<button class="btn btn-secondary" onclick="loadEmployees()">
							<i class="fas fa-users"></i> Управление сотрудниками
						</button>
						<button class="btn btn-warning" onclick="checkReportErrors()">
							<i class="fas fa-exclamation-triangle"></i> Проверить ошибки
						</button>
						<button class="btn btn-primary" onclick="refreshDashboard()">
							<i class="fas fa-sync"></i> Обновить данные
						</button>
					</div>
                `;
                
                mainContent.innerHTML = dashboardHtml;
				// Восстанавливаем ранее выбранный магазин
				if (typeof window.filterByStore === 'function') {
					setTimeout(() => window.filterByStore(window.dashboardStoreFilter || ''), 0);
				}
                
                // Добавляем функцию фильтрации по магазину
                window.filterByStore = function(store) {
				// Запоминаем выбор
				window.dashboardStoreFilter = store;

				const rows = document.querySelectorAll('.table-container tbody tr');
				rows.forEach(row => {
					const storeCell = row.querySelector('td:nth-child(3)');
					if (store === '' || (storeCell && storeCell.textContent === store)) {
						row.style.display = '';
					} else {
						row.style.display = 'none';
					}
				});

				// Пересчёт итоговых сумм
				let totalPurchase = 0, totalExpense = 0, totalIncome = 0,
					totalEncashment = 0, totalRevenue = 0, totalCashless = 0;

				rows.forEach(row => {
					if (row.style.display !== 'none') {
						totalPurchase   += parseFloat(row.querySelector('td:nth-child(6)')?.innerText.replace(/[^\d-]/g, '') || 0);
						totalExpense    += parseFloat(row.querySelector('td:nth-child(8)')?.innerText.replace(/[^\d-]/g, '') || 0);
						totalIncome     += parseFloat(row.querySelector('td:nth-child(10)')?.innerText.replace(/[^\d-]/g, '') || 0);
						totalEncashment += parseFloat(row.querySelector('td:nth-child(11)')?.innerText.replace(/[^\d-]/g, '') || 0);
						totalRevenue    += parseFloat(row.querySelector('td:nth-child(12)')?.innerText.replace(/[^\d-]/g, '') || 0);
						totalCashless   += parseFloat(row.querySelector('td:nth-child(13)')?.innerText.replace(/[^\d-]/g, '') || 0);
					}
				});

				const formatCurrency = (num) => new Intl.NumberFormat('ru-RU').format(num);

				const summaryPurchase   = document.getElementById('summaryPurchase');
				const summaryExpense    = document.getElementById('summaryExpense');
				const summaryIncome     = document.getElementById('summaryIncome');
				const summaryEncashment = document.getElementById('summaryEncashment');
				const summaryRevenue    = document.getElementById('summaryRevenue');
				const summaryCashless   = document.getElementById('summaryCashless');

				if (summaryPurchase)   summaryPurchase.textContent   = `(${formatCurrency(totalPurchase)})`;
				if (summaryExpense)    summaryExpense.textContent    = `(${formatCurrency(totalExpense)})`;
				if (summaryIncome)     summaryIncome.textContent     = `(${formatCurrency(totalIncome)})`;
				if (summaryEncashment) summaryEncashment.textContent = `(${formatCurrency(totalEncashment)})`;
				if (summaryRevenue)    summaryRevenue.textContent    = `(${formatCurrency(totalRevenue)})`;
				if (summaryCashless)   summaryCashless.textContent   = `(${formatCurrency(totalCashless)})`;

				// Подсветка активной кнопки (теперь по data-store, а не по тексту)
				const buttons = document.querySelectorAll('.store-filter-btn');
				buttons.forEach(btn => {
					if (btn.dataset.store === store) {
						btn.style.boxShadow = '0 0 0 3px #1d4ed8';
						btn.style.transform = 'translateY(-2px)';
					} else {
						btn.style.boxShadow = '';
						btn.style.transform = '';
					}
				});
			};
                
            } else {
                // Старый код для обычных продавцов
                const dashboardData = data.data;
				// Убедимся, что currentYear определён
				if (!dashboardData.currentYear) {
					dashboardData.currentYear = new Date().getFullYear();
				}
                
                // Форматируем числа для отображения
                const formatNumber = (num) => new Intl.NumberFormat('ru-RU').format(num);
                const formatCurrency = (num) => `${formatNumber(num)} ₽`;
                
                // Определяем цвет для изменения продаж
                const getSalesChangeColor = (change) => {
                    if (change > 0) return 'positive';
                    if (change < 0) return 'negative';
                    return 'neutral';
                };
                
                const salesChangeClass = getSalesChangeColor(dashboardData.sales_change);
                const salesChangeIcon = dashboardData.sales_change > 0 ? '📈' : (dashboardData.sales_change < 0 ? '📉' : '➡️');
                
                const dashboardHtml = `
                    <div class="header">
                        <h1>Мой дашборд</h1>
                        <p style="margin-bottom: 0;">Статистика за ${dashboardData.month_name} ${dashboardData.currentYear}</p>
                    </div>
                    
					<!-- Пояснение к статистике для сотрудника -->
<div style="background: var(--bg); border-radius: 8px; margin-top: 1rem; margin-bottom: 1rem;">
    <h4 style="margin-bottom: 1rem; color: var(--text-secondary);">
        <i class="fas fa-info-circle"></i> Пояснение
    </h4>
    <ul style="color: var(--text-secondary); padding-left: 1.5rem; margin: 0;">
        <li>Опоздание считается при открытии магазина после 9:59</li>
        <li>Для получения +7% премии нужно открывать магазин до 9:45</li>
        <li>Каждое опоздание снижает процент премии на 7%</li>
        <li style="color:red">Если за месяц было 3 и более опозданий, то в следующем месяце штраф за опоздание будет в два раза больше!</li>
    </ul>
</div>
					
                    <!-- Основные метрики -->
                    <div class="stats-grid">
					    <div class="stat-card">
    <div class="stat-icon late">
        <i class="fas fa-clock"></i>
    </div>
    <div class="stat-info">
        <div style="text-align: center; margin-bottom: 0.25rem;">
            <span style="font-size: 2rem; font-weight: 700;">${dashboardData.late_count}</span>
        </div>
        <h3 style="text-align: center; margin-top: 0;">
            Опоздани${dashboardData.late_count === 1 ? 'е' : (dashboardData.late_count >= 2 && dashboardData.late_count <= 4 ? 'я' : 'й')} в этом месяце
        </h3>
        <div style="display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 0.5rem;">
            <span class="stat-change ${dashboardData.late_count <= 1 ? 'positive' : (dashboardData.late_count <= 2 ? 'warning' : 'negative')}">
                ${dashboardData.late_status}
            </span>
        </div>
        
        <!-- Прогресс-бар опозданий (лимит 2 опоздания) -->
        <div style="margin: 0.75rem 0;">
            <div style="display: flex; justify-content: space-between; font-size: 0.7rem; color: var(--text-secondary); margin-bottom: 0.25rem;">
                <span></span>
                <span>Лимит</span>
            </div>
            <div style="display: flex; gap: 2px; height: 8px; background: var(--bg); border-radius: 4px; overflow: hidden;">
                ${Array.from({length: 2}, (_, i) => `
                    <div style="flex: 1; background: ${i < dashboardData.late_count 
                        ? (dashboardData.late_count <= 1 ? 'var(--success)' : (dashboardData.late_count <= 2 ? 'var(--warning)' : 'var(--error)')) 
                        : 'var(--border)'};"></div>
                `).join('')}
            </div>
        </div>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.5rem;">
            <span style="font-size: 0.8rem; color: var(--text-secondary);">
                <i class="fas fa-clock"></i> после 10:00
            </span>
            <span style="font-weight: 600; color: ${dashboardData.total_fine > 0 ? 'var(--error)' : 'var(--text-secondary)'};">
                ${dashboardData.total_fine > 0 ? `Штраф: ${dashboardData.total_fine} ₽` : 'Без штрафа'}
            </span>
        </div>
    </div>
</div>
                        
                        <div class="stat-card">
    <div class="stat-icon bonus">
        <i class="fas fa-trophy"></i>
    </div>
    <div class="stat-info">
        <h3>Пунктуальность</h3>
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <div class="stat-value">${dashboardData.bonus_percentage}%</div>
        </div>
        <div class="stat-change positive">
            ${dashboardData.bonus_message}
        </div>
        <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.5rem;">
            Открытие магазина до 9:45
        </div>
		<br />
		<div class="stat-change positive">
		    <button class="btn" style="padding: 1rem 0.8rem; font-size: 1.25rem; font-weight: 600; border-radius: 20px;" onclick="showBonusDetails(<?php echo $user['id']; ?>, ${dashboardData.current_month}, ${dashboardData.current_year})">
				<i class="fas fa-info-circle" style="margin-right: 0.3rem;"></i> детали
			</button>
		</div>
    </div>
</div>
                        
						<div class="stat-card">
							<div class="stat-icon sales">
								<i class="fas fa-chart-line"></i>
							</div>
							<div class="stat-info">
								<h3>Выручка за месяц</h3>
								<div class="stat-value">${formatCurrency(dashboardData.monthly_sales)}</div>
								<!-- Блок с рейтингом -->
								<div style="font-size: 0.9rem; color: var(--text-secondary); margin-top: 0.5rem; border-top: 1px dashed var(--border); padding-top: 0.5rem;">
									<div style="display: flex; justify-content: space-between; margin-bottom: 0.25rem;">
										<span>Лидер по выручке:</span>
										<strong>${dashboardData.max_revenue ? formatCurrency(dashboardData.max_revenue) : '0'}</strong>
									</div>
									<div style="display: flex; justify-content: space-between;">
										<span>Ваше место:</span>
										<strong>${dashboardData.user_rank ? dashboardData.user_rank : '?'} из ${dashboardData.total_employees ? dashboardData.total_employees : '?'}</strong>
									</div>
								</div>
							</div>
						</div>
											
                        <div class="stat-card">
                            <div class="stat-icon rating">
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="stat-info">
                                <h3>Рейтинг в компании</h3>
                                <div class="stat-value">???/5.0</div> <!-- ${dashboardData.rating}/5.0 -->
                                <div class="stat-change positive">
                                    ???<!--${dashboardData.rating_message}-->
                                </div>
                                ${dashboardData.total_employees > 0 ? `
                                    <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.5rem;">
                                        Место в рейтинге: ??? из ???
                                    </div> <!-- ${dashboardData.user_rank} из ${dashboardData.total_employees} -->
                                ` : ''}
                            </div>
                        </div>
                        
                                                                    
                    </div>
                    
                    <!-- Детальная информация -->
                    <div class="card">
                        <h2 class="card-title"><i class="fas fa-chart-pie"></i> Детальная статистика</h2>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-top: 1rem;">
                            <!-- Блок опозданий -->
                            <div class="form-section">
                                <h3><i class="fas fa-clock"></i> Трудовая дисциплина</h3>
                                <div style="margin-bottom: 1rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Опоздания:</span>
                                        <strong>${dashboardData.late_count}</strong>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 8px; overflow: hidden;">
                                        <div style="width: ${Math.min(dashboardData.late_count * 50, 100)}%; height: 100%; background: ${dashboardData.late_count <= 2 ? 'var(--success)' : (dashboardData.late_count <= 2 ? 'var(--warning)' : 'var(--error)')};"></div>
                                    </div>
                                    <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.25rem;">
                                        Шкала: 0 (Отлично), 1 (внимание), 2+ (превышение)
                                    </div>
                                </div>
                                
								<div style="margin-top: 1.5rem; padding-top: 1rem; border-top: 1px dashed var(--border);">
    <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.5rem;">
        <div style="background: linear-gradient(135deg, var(--primary), var(--accent)); width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white;">
            <i class="fas fa-calendar-check"></i>
        </div>
        <div>
            <div style="font-weight: 600; font-size: 1.1rem;">Отработано дней </div>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary);">${dashboardData.reports_count}</div>
        </div>
    </div>
    
    
</div>
								
                                <!--div style="margin-bottom: 1rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Заполнено отчётов:</span>
                                        <strong>${dashboardData.reports_count} из ${dashboardData.total_working_days}</strong>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 8px; overflow: hidden;">
                                        <div style="width: ${dashboardData.work_days_percentage}%; height: 100%; background: var(--primary);"></div>
                                    </div>
                                </div-->
                            </div>
                            
                            <!-- Блок продаж и премии -->
                            <div class="form-section">
                                <h3><i class="fas fa-money-bill-wave"></i> Финансовые показатели</h3>
                                <div style="margin-bottom: 1rem;">
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Продажи текущий месяц:</span>
                                        <strong>${formatCurrency(dashboardData.monthly_sales)}</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Продажи прошлый месяц:</span>
                                        <strong>${formatCurrency(dashboardData.last_month_sales)}</strong>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                                        <span>Изменение продаж:</span>
                                        <strong class="${salesChangeClass}">${dashboardData.sales_change > 0 ? '+' : ''}${dashboardData.sales_change}%</strong>
                                    </div>
                                </div>
                                
                                <!--div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>План продаж (Премия + 10 000 ₽):</span>
                                        <strong>${formatCurrency(dashboardData.sales_target)}</strong>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 8px; overflow: hidden; margin-bottom: 0.5rem;">
                                        <div style="width: ${Math.min(dashboardData.sales_percentage, 100)}%; height: 100%; background: ${dashboardData.sales_percentage >= 100 ? 'var(--success)' : (dashboardData.sales_percentage >= 80 ? 'var(--warning)' : 'var(--error)')};"></div>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span>Выполнение плана:</span>
                                        <strong>${dashboardData.sales_percentage}%</strong>
                                    </div>
                                </div-->
                            </div>
                            
                            <!-- Блок рейтинга -->
                            <div class="form-section">
                                <h3><i class="fas fa-chart-bar"></i> Рейтинг и достижения</h3>
                                <div style="text-align: center; margin-bottom: 1.5rem;">
                                    <div style="font-size: 3rem; color: var(--warning); margin-bottom: 0.5rem;">
                                        ???<!--${dashboardData.rating.toFixed(1)}-->
                                    </div>
                                    <!--div style="color: var(--text-secondary); font-size: 0.875rem;">
                                        Средний рейтинг за последние 30 дней
                                    </div-->
                                </div>
                                
                                <div style="display: flex; justify-content: space-around; margin-bottom: 1rem;">
                                    <!--div style="text-align: center;">
                                        <div style="font-size: 1.5rem; font-weight: bold; color: var(--primary);"><!${dashboardData.reports_count}</div>
                                        <div style="font-size: 0.75rem; color: var(--text-secondary);">Отчётов</div>
                                    </div-->
                                    <div style="text-align: center;">
                                        <div style="font-size: 1.5rem; font-weight: bold; color: var(--success);">${dashboardData.bonus_percentage}%</div>
                                        <div style="font-size: 0.75rem; color: var(--text-secondary);">Премия</div>
                                    </div>
                                    ${dashboardData.total_employees > 0 ? `
                                        <div style="text-align: center;">
                                            <div style="font-size: 1.5rem; font-weight: bold; color: var(--accent);">???<!--${dashboardData.user_rank}--></div>
                                            <div style="font-size: 0.75rem; color: var(--text-secondary);">Место</div>
                                        </div>
                                    ` : ''}
                                </div>
                                
                                <!--div style="background: var(--bg); padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                                    <div style="font-size: 0.875rem; color: var(--text-secondary); margin-bottom: 0.5rem;">
                                        <i class="fas fa-lightbulb"></i> Рекомендации:
                                    </div>
                                    <ul style="font-size: 0.75rem; padding-left: 1.5rem; margin: 0;">
                                        ${dashboardData.late_count > 2 ? '<li>Старайтесь не опаздывать</li>' : '<li>Отличная дисциплина!</li>'}
                                        ${dashboardData.sales_percentage < 80 ? '<li>Увеличьте продажи для получения премии</li>' : (dashboardData.sales_percentage < 100 ? '<li>Вы близки к выполнению плана!</li>' : '<li>План выполнен! Так держать!</li>')}
                                        ${dashboardData.rating < 4.5 ? '<li>Работайте над улучшением рейтинга</li>' : '<li>Вы - один из лучших!</li>'}
                                    </ul>
                                </div-->
                            </div>
                        </div>
                        
                        <!-- Прогресс-бары ->
                        <div style="margin-top: 2rem;">
                            <h3 style="margin-bottom: 1rem; font-size: 1rem; color: var(--text-secondary);">
                                <i class="fas fa-tasks"></i> Прогресс по целям
                            </h3>
                            
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1rem;">
                                <!-- Прогресс по продажам ->
                                <div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Продажи:</span>
                                        <span>${dashboardData.sales_percentage}%</span>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 10px; overflow: hidden;">
                                        <div style="width: ${Math.min(dashboardData.sales_percentage, 100)}%; height: 100%; background: linear-gradient(90deg, var(--primary), var(--success));"></div>
                                    </div>
                                </div>
                                
                                <!-- Прогресс по отчётам ->
                                <div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Отчёты:</span>
                                        <span>${dashboardData.work_days_percentage}%</span>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 10px; overflow: hidden;">
                                        <div style="width: ${dashboardData.work_days_percentage}%; height: 100%; background: linear-gradient(90deg, var(--accent), var(--primary));"></div>
                                    </div>
                                </div>
                                
                                <!-- Прогресс по дисциплине ->
                                <div>
                                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                        <span>Дисциплина:</span>
                                        <span>${100 - (dashboardData.late_count * 20)}%</span>
                                    </div>
                                    <div style="background: var(--bg); border-radius: 8px; height: 10px; overflow: hidden;">
                                        <div style="width: ${100 - (dashboardData.late_count * 20)}%; height: 100%; background: linear-gradient(90deg, var(--warning), var(--success));"></div>
                                    </div>
                                </div>
                            </div>
                        </div-->
                    </div>
                    
                    <!-- Кнопки действий -->
                    <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                        <button class="btn btn-secondary" onclick="loadDailyReport()">
                            <i class="fas fa-clipboard-check"></i> Перейти к отчёту
                        </button>
                        <button class="btn btn-primary" onclick="refreshDashboard()">
                            <i class="fas fa-sync"></i> Обновить данные
                        </button>
                    </div>
                `;
                
                mainContent.innerHTML = dashboardHtml;
            }
        })
        .catch(error => {
            console.error('Ошибка загрузки дашборда:', error);
            mainContent.innerHTML = `
                <div class="header">
                    <h1>Ошибка загрузки дашборда</h1>
                    <p>Не удалось загрузить данные</p>
                </div>
                <div class="card">
                    <p style="text-align: center; color: var(--error); padding: 1rem;">
                        <i class="fas fa-exclamation-triangle"></i> ${error.message || 'Ошибка соединения с сервером'}
                    </p>
                    <div style="text-align: center;">
                        <button class="btn btn-secondary" onclick="loadDashboard()">
                            <i class="fas fa-redo"></i> Попробовать снова
                        </button>
                        <button class="btn btn-primary" onclick="loadDailyReport()">
                            <i class="fas fa-clipboard-check"></i> Перейти к отчёту
                        </button>
                    </div>
                </div>
            `;
        });
}

// Функция обновления дашборда
function refreshDashboard() {
    loadDashboard();
    showNotification('Дашборд обновлён', 'success');
}
// Полный сброс фильтров: текущий месяц/год + «Все магазины»
function resetDashboardFilters() {
    window.dashboardMonth = new Date().getMonth() + 1;
    window.dashboardYear  = new Date().getFullYear();
    window.dashboardStoreFilter = '';
    loadDashboard(window.dashboardMonth, window.dashboardYear);
    showNotification('Фильтры сброшены', 'success');
}
// Функция проверки ошибок в отчётах (с проверкой прошлого месяца)
function checkReportErrors() {
    const mainContent = document.getElementById('main-content');
    
    // ⚠️ Читаем фильтры ДО того, как innerHTML уничтожит форму!
    const currentMonth = parseInt(
        document.getElementById('filterDashboardMonth')?.value
        || window.dashboardMonth
        || (new Date().getMonth() + 1)
    );
    const currentYear = parseInt(
        document.getElementById('filterDashboardYear')?.value
        || window.dashboardYear
        || new Date().getFullYear()
    );
    
    // Запоминаем — loadDashboard после закрытия модалки использует эти же значения
    window.dashboardMonth = currentMonth;
    window.dashboardYear = currentYear;
    
    // Только теперь можно безопасно уничтожать DOM
    mainContent.innerHTML = `
        <div style="text-align: center; padding: 2rem;">
            <i class="fas fa-spinner fa-spin fa-2x"></i>
            <p>Проверка отчётов на ошибки (текущий + прошлый месяц)...</p>
        </div>
    `;
    
    // Вычисляем прошлый месяц
    let prevMonth = currentMonth - 1;
    let prevYear = currentYear;
    
    if (prevMonth < 1) {
        prevMonth = 12;
        prevYear = currentYear - 1;
    }
    
    // Собираем обе выборки
    const promises = [
        fetch(`ajax.php?action=get_all_reports&month=${currentMonth}&year=${currentYear}`),
        fetch(`ajax.php?action=get_all_reports&month=${prevMonth}&year=${prevYear}`)
    ];
    
    Promise.all(promises)
        .then(responses => Promise.all(responses.map(r => r.json())))
        .then(([currentData, prevData]) => {
            // Объединяем отчёты из обоих месяцев
            let allReports = [];
            
            if (currentData.reports && currentData.reports.length > 0) {
                allReports = allReports.concat(currentData.reports);
            }
            
            if (prevData.reports && prevData.reports.length > 0) {
                allReports = allReports.concat(prevData.reports);
            }
            
            if (allReports.length === 0) {
                showNotification('Нет отчётов для проверки за текущий и прошлый месяц', 'warning');
                loadDashboard();
                return;
            }
            
            // Сортируем отчёты по дате и магазину
            const sortedReports = allReports.sort((a, b) => {
                if (a.store === b.store) {
                    return new Date(a.report_date) - new Date(b.report_date);
                }
                return a.store.localeCompare(b.store);
            });
            
            // Группируем отчёты по магазинам для проверки кассы
            const reportsByStore = {};
            sortedReports.forEach(report => {
                if (!reportsByStore[report.store]) {
                    reportsByStore[report.store] = [];
                }
                reportsByStore[report.store].push(report);
            });
                        // Создаем карты sales_data для обоих месяцев
            const salesDataMapCurrent = currentData.sales_data || {};
            const salesDataMapPrev = prevData.sales_data || {};
            
            // Объединяем карты sales_data из обоих месяцев
            const salesDataMap = { ...salesDataMapPrev, ...salesDataMapCurrent };
            // Собираем ошибки
            const errors = [];
            
            sortedReports.forEach((report, index) => {
                // Проверка 1: Касса начало + Выручка + Приход - Закупка - Расход - Инкассация - Безналичные = 0
                const expectedCashEnd = 
                    (report.cash_start || 0) + 
                    (report.revenue || 0) + 
                    (report.income || 0) - 
                    (report.purchase || 0) - 
                    (report.expense || 0) - 
                    (report.encashment || 0) - 
                    (report.cashless || 0);
                
                if (expectedCashEnd !== (report.cash_end || 0)) {
                    errors.push({
                        type: 'cash_calculation',
                        report_id: report.id,
                        report_date: report.report_date,
                        employee_name: report.employee_name,
                        store: report.store,
                        month: new Date(report.report_date).getMonth() + 1,
                        year: new Date(report.report_date).getFullYear(),
                        message: `Неверный расчёт кассы. Должно быть: ${expectedCashEnd}, указано: ${report.cash_end || 0}, разница: ${expectedCashEnd - (report.cash_end || 0)}`,
                        details: {
                            cash_start: report.cash_start || 0,
                            revenue: report.revenue || 0,
                            income: report.income || 0,
                            purchase: report.purchase || 0,
                            expense: report.expense || 0,
                            encashment: report.encashment || 0,
                            cashless: report.cashless || 0,
                            expected: expectedCashEnd,
                            actual: report.cash_end || 0
                        }
                    });
                }
                
                // Проверка 2: Касса начало должно совпадать с Касса конец прошлого отчёта
				const storeReports = reportsByStore[report.store];
				const currentIndex = storeReports.findIndex(r => r.id === report.id);

				if (currentIndex > 0) {
					const prevReport = storeReports[currentIndex - 1];
					
					// Проверяем, что предыдущий отчёт существует и за предыдущий день
					const currentDate = new Date(report.report_date);
					const prevDate = new Date(prevReport.report_date);
					
					// Разница в днях между отчётами
					const dayDiff = Math.round((currentDate - prevDate) / (1000 * 60 * 60 * 24));
					
					if (dayDiff === 1) {
						// Отчёты за соседние дни - проверяем непрерывность кассы
						if ((report.cash_start || 0) !== (prevReport.cash_end || 0)) {
							errors.push({
								type: 'cash_continuity',
								report_id: report.id,
								report_date: report.report_date,
								employee_name: report.employee_name,
								store: report.store,
								month: new Date(report.report_date).getMonth() + 1,
								year: new Date(report.report_date).getFullYear(),
								message: `Касса начало (${report.cash_start || 0}) не совпадает с Касса конец предыдущего дня (${prevReport.cash_end || 0}), разница: ${(report.cash_start || 0) - (prevReport.cash_end || 0)}`,
								details: {
									current_cash_start: report.cash_start || 0,
									prev_report_date: prevReport.report_date,
									prev_employee: prevReport.employee_name,
									prev_cash_end: prevReport.cash_end || 0,
									prev_month: new Date(prevReport.report_date).getMonth() + 1,
									prev_year: new Date(prevReport.report_date).getFullYear()
								}
							});
						}
					} else if (dayDiff > 1) {
						// Есть пропущенные дни - отчёт не сделан
						errors.push({
							type: 'missing_report',
							report_id: report.id,
							report_date: report.report_date,
							employee_name: report.employee_name,
							store: report.store,
							month: new Date(report.report_date).getMonth() + 1,
							year: new Date(report.report_date).getFullYear(),
							message: `Пропущен отчёт! Отчёт за ${report.report_date} следует после отчёта за ${prevReport.report_date} (разница ${dayDiff} ${dayDiff === 1 ? 'день' : 'дней'})`,
							details: {
								current_cash_start: report.cash_start || 0,
								current_report_date: report.report_date,
								prev_report_date: prevReport.report_date,
								prev_employee: prevReport.employee_name,
								prev_cash_end: prevReport.cash_end || 0,
								days_missing: dayDiff - 1,
								missing_dates: [] // Можно добавить вычисление пропущенных дат
							}
						});
					}
					// Если dayDiff === 0 - это отчёты за один день (дубликат)
					// Если dayDiff < 0 - неправильный порядок в данных
				}
				                // Проверка 3: Сверка выручки с sales_data
                const salesKey = report.report_date + '_' + report.store;
                const salesData = salesDataMap[salesKey];
                
                if (salesData) {
                    // Проверка выручки (total_amount vs revenue)
                    if (Math.abs((report.revenue || 0) - salesData.revenue) > 1) {
                        errors.push({
                            type: 'revenue_mismatch',
                            report_id: report.id,
                            report_date: report.report_date,
                            employee_name: report.employee_name,
                            store: report.store,
                            month: new Date(report.report_date).getMonth() + 1,
                            year: new Date(report.report_date).getFullYear(),
                            message: `В отчёте: ${report.revenue || 0}, в sales_data: ${salesData.revenue}, разница: ${(report.revenue || 0) - salesData.revenue}`,
                            details: {
                                report_value: report.revenue || 0,
                                sales_value: salesData.revenue,
                                field: 'revenue'
                            }
                        });
                    }
                    
                    // Проверка безнала (card_amount vs cashless)
                    if (Math.abs((report.cashless || 0) - salesData.cashless) > 1) {
                        errors.push({
                            type: 'cashless_mismatch',
                            report_id: report.id,
                            report_date: report.report_date,
                            employee_name: report.employee_name,
                            store: report.store,
                            month: new Date(report.report_date).getMonth() + 1,
                            year: new Date(report.report_date).getFullYear(),
                            message: `В отчёте: ${report.cashless || 0}, в sales_data: ${salesData.cashless}, разница: ${(report.cashless || 0) - salesData.cashless}`,
                            details: {
                                report_value: report.cashless || 0,
                                sales_value: salesData.cashless,
                                field: 'cashless'
                            }
                        });
                    }
                } else {
                    // Если нет данных в sales_data за этот день
                    errors.push({
                        type: 'missing_sales_data',
                        report_id: report.id,
                        report_date: report.report_date,
                        employee_name: report.employee_name,
                        store: report.store,
                        month: new Date(report.report_date).getMonth() + 1,
                        year: new Date(report.report_date).getFullYear(),
                        message: `Отсутствуют данные в sales_data за ${report.report_date} по магазину ${report.store}`,
                        details: {
                            missing_date: report.report_date,
                            missing_store: report.store
                        }
                    });
                }
            });
            
            // Группируем ошибки по месяцам для статистики
            const errorsByMonth = {
                current: errors.filter(e => e.month === currentMonth && e.year === currentYear),
                previous: errors.filter(e => e.month === prevMonth && e.year === prevYear)
            };
            
            // Отображаем результаты проверки
            showErrorsModal(errors, currentMonth, currentYear, prevMonth, prevYear, allReports.length, errorsByMonth);
            
            // Возвращаем дашборд
            loadDashboard(currentMonth, currentYear);
            
        })
        .catch(error => {
            console.error('Ошибка проверки:', error);
            showNotification('Ошибка при проверке отчётов', 'error');
            loadDashboard();
        });
}

// Функция показа модального окна с ошибками (с фильтрацией по типу)
function showErrorsModal(errors, currentMonth, currentYear, prevMonth, prevYear, totalReports, errorsByMonth) {
    const monthNames = {
        1: 'Январь', 2: 'Февраль', 3: 'Март', 4: 'Апрель',
        5: 'Май', 6: 'Июнь', 7: 'Июль', 8: 'Август',
        9: 'Сентябрь', 10: 'Октябрь', 11: 'Ноябрь', 12: 'Декабрь'
    };
    
    // Сохраняем ошибки глобально — понадобится для фильтрации
    window.currentErrorsList = errors;
    
    // Считаем количество по каждому типу
    const cashCalcErrors          = errors.filter(e => e.type === 'cash_calculation');
    const cashContErrors          = errors.filter(e => e.type === 'cash_continuity');
    const missingReportErrors     = errors.filter(e => e.type === 'missing_report');
    const revenueMismatchErrors   = errors.filter(e => e.type === 'revenue_mismatch');
    const cashlessMismatchErrors  = errors.filter(e => e.type === 'cashless_mismatch');
    const missingSalesDataErrors  = errors.filter(e => e.type === 'missing_sales_data');
    
    let modalContent = '';
    
    if (errors.length === 0) {
        modalContent = `
            <div style="text-align: center; padding: 2rem;">
                <div style="width: 80px; height: 80px; background: var(--success); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem;">
                    <i class="fas fa-check" style="font-size: 2.5rem; color: white;"></i>
                </div>
                <h3 style="color: var(--success); margin-bottom: 0.5rem;">Ошибок не найдено!</h3>
                <p style="color: var(--text-secondary);">
                    Все ${totalReports} отчётов за ${monthNames[prevMonth]} ${prevYear} и ${monthNames[currentMonth]} ${currentYear} проверены.<br>
                    Ошибок в расчётах и непрерывности кассы не обнаружено.
                </p>
            </div>
        `;
    } else {
        const cellStyle = 'padding: 1rem; border-radius: 8px; text-align: center; cursor: pointer; transition: all 0.2s; border: none;';
        const allCellStyle = cellStyle + ' background: #e0e7ff;';
        const calcCellStyle = cellStyle + ' background: #fef3c7;';
        const contCellStyle = cellStyle + ' background: #fee2e2;';
        const missCellStyle = cellStyle + ' background: #e0e7ff;';
        const revCellStyle  = cellStyle + ' background: #c7d2fe;';
        const cashCellStyle = cellStyle + ' background: #f3e8ff;';
        const salesCellStyle = cellStyle + ' background: #fed7aa;';
        
        modalContent = `
            <div style="margin-bottom: 1.5rem;">
                <h3 style="color: var(--error); margin-bottom: 0.5rem;">
                    <i class="fas fa-exclamation-triangle"></i> Найдено ${errors.length} ошибок
                </h3>
                <p style="color: var(--text-secondary); margin-bottom: 0.5rem;">
                    Проверено ${totalReports} отчётов за ${monthNames[prevMonth]} ${prevYear} и ${monthNames[currentMonth]} ${currentYear}
                </p>
                <p style="color: var(--text-secondary); margin-bottom: 1rem; font-size: 0.875rem;">
                    <i class="fas fa-info-circle"></i> Нажмите на карточку, чтобы отфильтровать ошибки по типу
                </p>
                
                <div style="display: grid; grid-template-columns: repeat(7, 1fr); gap: 1rem; margin-bottom: 1.5rem;">
                    <div class="error-filter-cell" data-type="all" onclick="filterErrorsByType('all', this)" style="${allCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #3730a3;">${errors.length}</div>
                        <div style="color: #3730a3; font-size: 0.875rem;">Все ошибки</div>
                    </div>
                    <div class="error-filter-cell" data-type="cash_calculation" onclick="filterErrorsByType('cash_calculation', this)" style="${calcCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #92400e;">${cashCalcErrors.length}</div>
                        <div style="color: #92400e; font-size: 0.875rem;">Ошибки расчёта кассы</div>
                    </div>
                    <div class="error-filter-cell" data-type="cash_continuity" onclick="filterErrorsByType('cash_continuity', this)" style="${contCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #991b1b;">${cashContErrors.length}</div>
                        <div style="color: #991b1b; font-size: 0.875rem;">Ошибки непрерывности</div>
                    </div>
                    <div class="error-filter-cell" data-type="missing_report" onclick="filterErrorsByType('missing_report', this)" style="${missCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #3730a3;">${missingReportErrors.length}</div>
                        <div style="color: #3730a3; font-size: 0.875rem;">Пропущенные отчёты</div>
                    </div>
                    <div class="error-filter-cell" data-type="revenue_mismatch" onclick="filterErrorsByType('revenue_mismatch', this)" style="${revCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #4338ca;">${revenueMismatchErrors.length}</div>
                        <div style="color: #4338ca; font-size: 0.875rem;">Несовпадение выручки</div>
                    </div>
                    <div class="error-filter-cell" data-type="cashless_mismatch" onclick="filterErrorsByType('cashless_mismatch', this)" style="${cashCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #6b21a8;">${cashlessMismatchErrors.length}</div>
                        <div style="color: #6b21a8; font-size: 0.875rem;">Несовпадение безнала</div>
                    </div>
                    <div class="error-filter-cell" data-type="missing_sales_data" onclick="filterErrorsByType('missing_sales_data', this)" style="${salesCellStyle}">
                        <div style="font-size: 2rem; font-weight: bold; color: #c2410c;">${missingSalesDataErrors.length}</div>
                        <div style="color: #c2410c; font-size: 0.875rem;">Нет данных sales_data</div>
                    </div>
                </div>
            </div>
            
            <div id="errorsListContainer" style="max-height: 60vh; overflow-y: auto;">
                ${errors.map(e => getErrorHtml(e)).join('')}
            </div>
        `;
    }
    
    const modalHtml = `
        <div class="modal" id="reportErrorsModal" style="display: flex;">
            <div class="modal-content" style="max-width: 1200px; max-height: 90vh;">
                <div class="modal-header">
                    <h3>Проверка ошибок в отчётах</h3>
                    <button class="close-modal" onclick="closeModal('reportErrorsModal')">&times;</button>
                </div>
                <div class="modal-body">
                    ${modalContent}
                </div>
            </div>
        </div>
    `;
    
    const existingModal = document.getElementById('reportErrorsModal');
    if (existingModal) existingModal.remove();
    
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Автоматически активируем «Все ошибки»
    if (errors.length > 0) {
        const allCell = document.querySelector('.error-filter-cell[data-type="all"]');
        if (allCell) {
            filterErrorsByType('all', allCell);
        }
    }
}

// Фильтрация ошибок по типу
function filterErrorsByType(type, clickedEl) {
    const container = document.getElementById('errorsListContainer');
    if (!container) return;
    
    const allErrors = window.currentErrorsList || [];
    const filtered = type === 'all' ? allErrors : allErrors.filter(e => e.type === type);
    
    // Обновляем визуальное состояние ячеек
    document.querySelectorAll('.error-filter-cell').forEach(cell => {
        if (cell === clickedEl) {
            cell.style.boxShadow = '0 0 0 3px #2563eb';
            cell.style.transform = 'scale(1.03)';
        } else {
            cell.style.boxShadow = 'none';
            cell.style.transform = 'scale(1)';
        }
    });
    
    // Отрисовываем отфильтрованные ошибки
    if (filtered.length === 0) {
        container.innerHTML = `
            <div style="text-align: center; padding: 2rem; color: var(--text-secondary);">
                <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 0.5rem;"></i>
                <p>Нет ошибок этого типа</p>
            </div>
        `;
    } else {
        container.innerHTML = filtered.map(e => getErrorHtml(e)).join('');
    }
}
// Функция для закрытия модального окна ошибок и редактирования отчёта
function closeErrorModalAndEditReport(reportId) {
    // Закрываем модальное окно с ошибками
    closeModal('reportErrorsModal');
    
    // Даём небольшую задержку для анимации закрытия
    setTimeout(() => {
        // Открываем окно редактирования отчёта
        editFullReport(reportId);
    }, 300); // 300ms - время анимации закрытия
}
// Вспомогательная функция для генерации HTML ошибки
function getErrorHtml(error) {
    // Определяем стили в зависимости от типа ошибки
    let backgroundColor, borderColor, icon, title;
    
    switch(error.type) {
        case 'cash_calculation':
            backgroundColor = '#fef3c7';
            borderColor = '#f59e0b';
            icon = '💰';
            title = 'Ошибка расчёта';
            break;
        case 'cash_continuity':
            backgroundColor = '#fee2e2';
            borderColor = '#ef4444';
            icon = '📅';
            title = 'Ошибка непрерывности';
            break;
		case 'revenue_mismatch':
            backgroundColor = '#c7d2fe';
            borderColor = '#4338ca';
            icon = '💰';
            title = 'Несовпадение выручки';
            break;
        case 'cashless_mismatch':
            backgroundColor = '#f3e8ff';
            borderColor = '#6b21a8';
            icon = '💳';
            title = 'Несовпадение безнала';
            break;
        case 'missing_sales_data':
            backgroundColor = '#fed7aa';
            borderColor = '#c2410c';
            icon = '📊';
            title = 'Нет данных в sales_data';
            break;
        case 'missing_report':
            backgroundColor = '#e0e7ff';
            borderColor = '#3730a3';
            icon = '📅';
            title = 'Пропущен отчёт!';
            break;
        default:
            backgroundColor = '#f3f4f6';
            borderColor = '#6b7280';
            icon = '❓';
            title = 'Неизвестная ошибка';
    }
    
    return `
        <div style="background: ${backgroundColor}; 
                    border-left: 4px solid ${borderColor}; 
                    padding: 1rem; 
                    margin-bottom: 1rem; 
                    border-radius: 0 8px 8px 0;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem; align-items: flex-start;">
                <div>
                    <strong>${icon} ${title}</strong>
                    <div style="font-size: 0.875rem; color: var(--text-secondary); margin-top: 0.25rem;">
                        ${formatDate(error.report_date)} • ${error.store}
                    </div>
                </div>
                <div>
                    <button class="btn btn-secondary" onclick="closeErrorModalAndEditReport(${error.report_id})" style="padding: 0.25rem 0.75rem; font-size: 0.75rem;">
                        <i class="fas fa-edit"></i> Исправить
                    </button>
                </div>
            </div>
            <div style="margin-bottom: 0.5rem; font-weight: 500;">
                ${error.employee_name}
            </div>
            <div style="margin-bottom: 0.75rem;">
                ${error.message}
            </div>
            <div style="font-size: 0.875rem; color: var(--text-secondary);">
                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    ${error.type === 'cash_calculation' ? `
                        <span>Касса: ${error.details.cash_start}</span>
                        <span>+ Выручка: ${error.details.revenue}</span>
                        <span>+ Приход: ${error.details.income}</span>
                        <span>- Закупка: ${error.details.purchase}</span>
                        <span>- Расход: ${error.details.expense}</span>
                        <span>- Инкассация: ${error.details.encashment}</span>
                        <span>- Безнал: ${error.details.cashless}</span>
                        <span>= Ожидаемо: ${error.details.expected}</span>
                        <span>≠ Факт: ${error.details.actual}</span>
                    ` : error.type === 'cash_continuity' ? `
                        <!--span>Касса начало: ${error.details.current_cash_start}</span>
                        <span>≠ Касса конец ${formatDate(error.details.prev_report_date)}: ${error.details.prev_cash_end}</span-->
                        <span>(${error.details.prev_employee})</span>
                    ` : error.type === 'missing_report' ? `
                        <span>Пропущено дней: ${error.details.days_missing}</span>
                        <span>Предыдущий отчёт: ${formatDate(error.details.prev_report_date)}</span>
                        <span>Касса конец предыдущего: ${error.details.prev_cash_end}</span>
                        <span>Касса начало текущего: ${error.details.current_cash_start}</span>
                    ` : error.type === 'revenue_mismatch' ? `
                        <!--span>Выручка в отчёте: ${error.details.report_value}</span>
                        <span>≠ Выручка в sales_data: ${error.details.sales_value}</span-->
                    ` : error.type === 'cashless_mismatch' ? `
                        <!--span>Безнал в отчёте: ${error.details.report_value}</span>
                        <span>≠ Безнал в sales_data: ${error.details.sales_value}</span-->
                    ` : error.type === 'missing_sales_data' ? `
                        <span>Дата: ${error.details.missing_date}</span>
                        <span>Магазин: ${error.details.missing_store}</span>
                        <span>Нет записи в таблице sales_data</span>
                    ` : `
                        <span>Тип ошибки: ${error.type}</span>
                    `}
                </div>
            </div>
        </div>
    `;
}

                // Загрузить список сотрудников
			function loadEmployees() {
				fetch('ajax.php?action=get_employees')
					.then(response => {
						if (!response.ok) {
							throw new Error('Ошибка сети: ' + response.status);
						}
						return response.json();
					})
					.then(data => {
						console.log('Данные сотрудников:', data); // Для отладки
						
						if (!data.employees) {
							throw new Error('Некорректный ответ от сервера');
						}
						
						const mainContent = document.getElementById('main-content');
						
						let activeEmployeesHtml = '';
						let inactiveEmployeesHtml = '';
						
						data.employees.forEach(employee => {
							// Исправленная строка с проверкой
							const initials = (employee.first_name?.charAt(0) || '') + 
											(employee.last_name?.charAt(0) || '');
							
							const rowHtml = `
							<tr>
								<td>
									<div style="display: flex; align-items: center; gap: 0.75rem; cursor: pointer;" onclick="showEmployeeStats(${employee.id})">
										<div class="user-avatar" style="width: 32px; height: 32px; font-size: 0.875rem; position: relative;">
											<img src="employees/${employee.id}.jpg" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%; position: absolute; top: 0; left: 0;" onerror="this.style.display='none';" alt="Фото">
											<div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, var(--primary), var(--accent)); border-radius: 50%;">
												${initials}
											</div>
										</div>
										<div>
											<div style="font-weight: 600;">${employee.last_name || ''} ${employee.first_name || ''}</div>
											<div style="font-size: 0.875rem; color: var(--text-secondary);">${employee.phone || ''}</div>
										</div>
									</div>
								</td>
								<td>${employee.store || ''}</td>
								<td>
									<span class="badge ${employee.role === 'admin' ? 'badge-error' : employee.role === 'deputy' ? 'badge-warning' : employee.role === 'manager' ? 'badge-info' : 'badge-success'}">
										${employee.role_name || 'Продавец'}
									</span>
								</td>
								<td>${employee.created_at || ''}</td>
								<td>
									<span class="badge ${employee.is_active ? 'badge-success' : 'badge-error'}">
										${employee.is_active ? 'Активен' : 'Заблокирован'}
									</span>
								</td>
								<td>
									<button class="btn ${employee.is_active ? 'btn-warning' : 'btn-success'}" 
											style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" 
											onclick="toggleEmployee(${employee.id || 0}, ${employee.is_active})">
										<i class="fas ${employee.is_active ? 'fa-ban' : 'fa-check'}"></i>
										${employee.is_active ? ' Блокировать' : ' Разблокировать'}
									</button>
								</td>
							</tr>
						`;
							
							if (employee.is_active) {
								activeEmployeesHtml += rowHtml;
							} else {
								inactiveEmployeesHtml += rowHtml;
							}
						});
                    
                    mainContent.innerHTML = `
                        <div class="header">
                            <h1>Управление сотрудниками</h1>
                            <p>Добавление и блокировка сотрудников</p>
                        </div>
                        
                        <div class="card">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                                <h2 class="card-title"><i class="fas fa-users"></i> Активные сотрудники</h2>
                                <button class="btn btn-success" onclick="openModal('addEmployeeModal')">
                                    <i class="fas fa-plus"></i> Добавить сотрудника
                                </button>
                            </div>
                            
                            ${activeEmployeesHtml ? `
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Сотрудник</th>
                                                <th>Магазин</th>
                                                <th>Роль</th>
                                                <th></th>
                                                <th>Статус</th>
                                                <th>Действия</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            ${activeEmployeesHtml}
                                        </tbody>
                                    </table>
                                </div>
                            ` : '<p style="text-align: center; color: var(--text-secondary); padding: 2rem;">Нет активных сотрудников</p>'}
                        </div>
                        
                        ${inactiveEmployeesHtml ? `
                            <div class="card">
                                <h2 class="card-title"><i class="fas fa-user-slash"></i> Заблокированные сотрудники</h2>
                                
                                <div class="table-container">
                                    <table>
                                        <thead>
                                            <tr>
                                                <th>Сотрудник</th>
                                                <th>Магазин</th>
                                                <th>Роль</th>
                                                <th></th>
                                                <th>Статус</th>
                                                <th>Действия</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            ${inactiveEmployeesHtml}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        ` : ''}
                        
                        <div class="card">
                            <h2 class="card-title"><i class="fas fa-chart-pie"></i> Статистика по сотрудникам</h2>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--primary);">${data.total_employees}</div>
                                    <div style="color: var(--text-secondary);">Всего сотрудников</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--success);">${data.active_employees}</div>
                                    <div style="color: var(--text-secondary);">Активных</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--error);">${data.inactive_employees}</div>
                                    <div style="color: var(--text-secondary);">Заблокированных</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--accent);">${data.reports_count}</div>
                                    <div style="color: var(--text-secondary);">Всего отчётов</div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    // Обработчик формы добавления сотрудника
                    const addEmployeeForm = document.getElementById('addEmployeeForm');
                    if (addEmployeeForm) {
                        addEmployeeForm.addEventListener('submit', function(e) {
                            const form = e.target;
                            const formData = new FormData(form);
                            
                            fetch('ajax.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    showNotification(data.message, 'success');
                                    closeModal('addEmployeeModal');
                                    loadEmployees();
                                    form.reset();
                                } else {
                                    showNotification(data.error, 'error');
                                }
                            })
                            .catch(error => {
                                showNotification('Ошибка при добавлении', 'error');
                            });
                            
                            e.preventDefault();
                        });
                    }
                });
        }
        
        // Загрузить все отчёты
        function loadAllReports() {
            const today = new Date();
            const currentMonth = today.getMonth() + 1;
            const currentYear = today.getFullYear();
            
            fetch(`ajax.php?action=get_all_reports&month=${currentMonth}&year=${currentYear}`)
                .then(response => response.json())
                .then(data => {
                    const mainContent = document.getElementById('main-content');
                    
                    let reportsHtml = '';
                    data.reports.forEach(report => {
                        reportsHtml += `
                            <tr>
                                <td style="white-space: nowrap;">${formatDate(report.report_date)}</td>
                                <td>${report.employee_name}</td>
                                <td>${report.store}</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.cash_start)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.cash_end)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.revenue)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.income)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.expense)} ₽</td>
                                <td>
                                    <button class="btn btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="editReport(${report.id})">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="deleteReport(${report.id})">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    
                    mainContent.innerHTML = `
                        <div class="header">
                            <h1>Все отчёты</h1>
                            <p>Просмотр и управление отчётами всех сотрудников</p>
                        </div>
                        
                        <div class="filters">
                            <h3><i class="fas fa-filter"></i> Фильтры</h3>
                            <div class="filter-row">
                                <div class="form-group">
                                    <label class="form-label">Месяц</label>
                                    <select id="filterMonth" class="form-input" onchange="filterReports()">
                                        <option value="1" ${currentMonth == 1 ? 'selected' : ''}>Январь</option>
                                        <option value="2" ${currentMonth == 2 ? 'selected' : ''}>Февраль</option>
                                        <option value="3" ${currentMonth == 3 ? 'selected' : ''}>Март</option>
                                        <option value="4" ${currentMonth == 4 ? 'selected' : ''}>Апрель</option>
                                        <option value="5" ${currentMonth == 5 ? 'selected' : ''}>Май</option>
                                        <option value="6" ${currentMonth == 6 ? 'selected' : ''}>Июнь</option>
                                        <option value="7" ${currentMonth == 7 ? 'selected' : ''}>Июль</option>
                                        <option value="8" ${currentMonth == 8 ? 'selected' : ''}>Август</option>
                                        <option value="9" ${currentMonth == 9 ? 'selected' : ''}>Сентябрь</option>
                                        <option value="10" ${currentMonth == 10 ? 'selected' : ''}>Октябрь</option>
                                        <option value="11" ${currentMonth == 11 ? 'selected' : ''}>Ноябрь</option>
                                        <option value="12" ${currentMonth == 12 ? 'selected' : ''}>Декабрь</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Год</label>
                                    <select id="filterYear" class="form-input" onchange="filterReports()">
                                        ${data.years.map(year => `
                                            <option value="${year}" ${year == currentYear ? 'selected' : ''}>${year}</option>
                                        `).join('')}
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Магазин</label>
                                    <select id="filterStore" class="form-input" onchange="filterReports()">
                                        <option value="">Все магазины</option>
                                        ${data.stores.map(store => `
                                            <option value="${store}">${store}</option>
                                        `).join('')}
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                                <h2 class="card-title"><i class="fas fa-database"></i> Отчёты за выбранный период</h2>
                                <button class="btn btn-secondary" onclick="exportReports()">
                                    <i class="fas fa-download"></i> Экспорт в Excel
                                </button>
                            </div>
                            
                            <div class="table-container">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Дата</th>
                                            <th>Сотрудник</th>
                                            <th>Магазин</th>
                                            <th>Касса начало</th>
                                            <th>Касса конец</th>
                                            <th>Выручка</th>
                                            <th>Приход</th>
                                            <th>Расход</th>
                                            <th>Действия</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${reportsHtml}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        
                        <div class="card">
                            <h2 class="card-title"><i class="fas fa-chart-bar"></i> Статистика за период</h2>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--primary);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_revenue)} ₽</div>
                                    <div style="color: var(--text-secondary);">Общая выручка</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--success);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_encashment)} ₽</div>
                                    <div style="color: var(--text-secondary);">Инкассация</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--error);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_cashless)} ₽</div>
                                    <div style="color: var(--text-secondary);">Безнал</div>
                                </div>
                                <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                    <div style="font-size: 2rem; font-weight: 700; color: var(--accent);">${data.summary.report_count}</div>
                                    <div style="color: var(--text-secondary);">Количество отчётов</div>
                                </div>
                            </div>
                        </div>
                    `;
                });
        }
        
		function loadLateness() {
			const mainContent = document.getElementById('main-content');
			
			mainContent.innerHTML = `
				<div class="header">
					<h1>Учёт опозданий</h1>
					<p>Учёт прихода и ухода сотрудников</p>
				</div>
				
				<div class="card">
					<h2 class="card-title"><i class="fas fa-plus-circle"></i> Добавить запись</h2>
					<form id="addLateForm">
						<div class="form-row">
							<div class="form-group">
								<label class="form-label">Магазин</label>
								<select name="store" id="lateStore" class="form-input" required>
									<option value="">Выберите магазин</option>
									<?php
									// Используем существующее подключение $pdo
									try {
										// Получаем список активных магазинов
										$stmt = $pdo->query("SELECT name FROM stores WHERE is_active = 1 AND name != 'Офис' ORDER BY name");
										$stores = $stmt->fetchAll(PDO::FETCH_ASSOC);
										
										foreach ($stores as $store) {
											echo '<option value="' . htmlspecialchars($store['name']) . '">' . htmlspecialchars($store['name']) . '</option>';
										}
									} catch(PDOException $e) {
										// В случае ошибки используем статический список
										$static_stores = ['Астраханская', 'Богдановка', 'Грэс', 'Гурзуфская', 'Заречное', 'Киевская', 'Никанорова'];
										foreach ($static_stores as $store) {
											echo '<option value="' . htmlspecialchars($store) . '">' . htmlspecialchars($store) . '</option>';
										}
									}
									?>
								</select>
							</div>
							<div class="form-group">
								<label class="form-label">Сотрудник</label>
								<select name="employee_id" id="lateEmployee" class="form-input" required>
									<option value="">Выберите сотрудника</option>
								</select>
							</div>
						</div>
						
						<div class="form-row">
							<div class="form-group">
								<label class="form-label">Дата работы</label>
								<input type="date" name="work_date" id="lateWorkDate" class="form-input" required value="${new Date().toISOString().split('T')[0]}">
							</div>
							<div class="form-group">
								<label class="form-label">Время прихода</label>
								<input type="time" name="arrival_time" id="lateArrivalTime" class="form-input" required value="09:45">
							</div>
							<div class="form-group">
								<label class="form-label">Время ухода</label>
								<input type="time" name="departure_time" id="lateDepartureTime" class="form-input">
							</div>
						</div>
						
						<div class="form-row">
							<div class="form-group">
								<label class="form-label">Причина опоздания</label>
												<textarea name="late_reason" id="lateReason" class="form-input" rows="3" placeholder="Укажите причину опоздания"></textarea>
							</div>
						</div>
						
						<div class="form-row">
							<div class="form-group">
								<label class="form-label" style="display: flex; align-items: center; gap: 0.5rem;">
									<input type="checkbox" name="is_excused" id="lateExcused" value="1">
									Уважительная причина
								</label>
							</div>
						</div>
						
						<div class="form-actions">
							<button type="submit" class="btn btn-success">
								<i class="fas fa-save"></i> Сохранить запись
							</button>
						</div>
					</form>
				</div>
				<!-- Карточка правил опозданий -->
				<div class="card">
					<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
						<h2 class="card-title"><i class="fas fa-cog"></i> Правила опозданий</h2>
						<button class="btn btn-success" onclick="addLateRule()">
							<i class="fas fa-plus"></i> Добавить правило
						</button>
					</div>
					
					<div class="table-container">
						<table id="lateRulesTable">
							<thead>
								<tr>
									<th>Магазин</th>
									<th>Опоздание после</th>
									<th>Для премии до</th>
									<th>Обновлено</th>
									<th>Действия</th>
								</tr>
							</thead>
							<tbody id="lateRulesBody">
								<tr>
									<td colspan="5" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
										Загрузка правил...
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
				
				<div class="filters">
					<h3><i class="fas fa-filter"></i> Фильтры</h3>
					<div class="filter-row">
						<div class="form-group">
							<label class="form-label">Месяц</label>
							<select id="filterLateMonth" class="form-input" onchange="filterLateRecords()">
								<option value="1">Январь</option>
								<option value="2">Февраль</option>
								<option value="3">Март</option>
								<option value="4">Апрель</option>
								<option value="5">Май</option>
								<option value="6">Июнь</option>
								<option value="7">Июль</option>
								<option value="8">Август</option>
								<option value="9">Сентябрь</option>
								<option value="10">Октябрь</option>
								<option value="11">Ноябрь</option>
								<option value="12">Декабрь</option>
							</select>
						</div>
						<div class="form-group">
							<label class="form-label">Год</label>
							<select id="filterLateYear" class="form-input" onchange="filterLateRecords()">
								<option value="${new Date().getFullYear()}">${new Date().getFullYear()}</option>
								<option value="${new Date().getFullYear() - 1}">${new Date().getFullYear() - 1}</option>
							</select>
						</div>
						<div class="form-group">
							<label class="form-label">Магазин</label>
							<select id="filterLateStore" class="form-input" onchange="filterLateRecords()">
								<option value="">Все магазины</option>
								<option value="Астраханская">Астраханская</option>
								<option value="Богдановка">Богдановка</option>
								<option value="Грэс">Грэс</option>
								<option value="Гурзуфская">Гурзуфская</option>
								<option value="Заречное">Заречное</option>
								<option value="Киевская">Киевская</option>
								<option value="Никанорова">Никанорова</option>
							</select>
						</div>
						<div class="form-group">
							<label class="form-label">Сотрудник</label>
							<select id="filterLateEmployee" class="form-input" onchange="filterLateRecords()">
								<option value="">Все сотрудники</option>
							</select>
						</div>
					</div>
				</div>
				
				<div class="card">
					<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
						<h2 class="card-title"><i class="fas fa-list"></i> Записи об опозданиях</h2>
						<button class="btn btn-secondary" onclick="refreshLateRecords()">
							<i class="fas fa-sync"></i> Обновить
						</button>
					</div>
					
					<div class="table-container">
						<table id="lateRecordsTable">
							<thead>
								<tr>
									<th>Дата</th>
									<th>Сотрудник</th>
									<th>Магазин</th>
									<th>Приход</th>
									<th>Уход</th>
									<th>Причина</th>
									<th>Статус</th>
									<th>Кем добавлено</th>
									<th colspan="2">Действия</th>
								</tr>
							</thead>
							<tbody id="lateRecordsBody">
								<tr>
									<td colspan="11" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
										Загрузка данных...
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			`;
			
			// Установить текущий месяц в фильтре
			const currentMonth = new Date().getMonth() + 1;
			document.getElementById('filterLateMonth').value = currentMonth;
			
			// Загрузить список сотрудников
			loadLateEmployees();
			
			// Загрузить записи
			loadLateRecords();
			
			// Обработчик формы добавления
			const addLateForm = document.getElementById('addLateForm');
			addLateForm.addEventListener('submit', function(e) {
				e.preventDefault();
				
				const formData = new FormData(this);
				formData.append('action', 'add_late_record');
				
				const submitBtn = this.querySelector('button[type="submit"]');
				const originalText = submitBtn.innerHTML;
				submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
				submitBtn.disabled = true;
				
				fetch('ajax.php', {
					method: 'POST',
					body: formData
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						showNotification(data.message, 'success');
						this.reset();
						document.getElementById('lateWorkDate').value = new Date().toISOString().split('T')[0];
						document.getElementById('lateArrivalTime').value = '09:45';
						loadLateRecords();
					} else {
						showNotification(data.error, 'error');
					}
				})
				.catch(error => {
					showNotification('Ошибка при сохранении', 'error');
				})
				.finally(() => {
					submitBtn.innerHTML = originalText;
					submitBtn.disabled = false;
				});
			});
		// Загрузить правила опозданий
		loadLateRules();
		}
		
		function loadExpiredProducts() {
			const mainContent = document.getElementById('main-content');
			const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;
			const userStore = '<?php echo $user['store']; ?>';
			const userAdditionalStore = '<?php echo $user['additional_store'] ?? ''; ?>';
			const userAdditionalStore2 = '<?php echo $user['additional_store_2'] ?? ''; ?>';
			
			mainContent.innerHTML = `
				<div class="header">
					<h1>Просрочка</h1>
					<p>Учёт товаров с истекающим сроком годности</p>
				</div>
				
				<div class="card">
					<h2 class="card-title"><i class="fas fa-exclamation-triangle"></i> Список просрочки</h2>
					<div style="margin-bottom: 1rem; display: flex; gap: 1rem; flex-wrap: wrap;">
						<button class="btn btn-success" id="toggleAddProductsBtn" onclick="toggleAddProducts()">
							<i class="fas fa-plus"></i> Добавить товары
						</button>
					</div>
					
					<div id="addProductsSection" style="display: none; margin-bottom: 1.5rem; padding: 1.5rem; background: var(--bg); border-radius: 8px; border: 1px solid var(--border);">
						<h3 style="margin-bottom: 1rem;"><i class="fas fa-plus-circle"></i> Внести товары</h3>
						${isManager ? `
						<div class="form-group" style="margin-bottom: 1rem;">
							<label class="form-label">Магазин</label>
							<select id="expiredStore" class="form-input">
								<option value="">Выберите магазин</option>
								<option value="Астраханская">Астраханская</option>
								<option value="Богдановка">Богдановка</option>
								<option value="Грэс">Грэс</option>
								<option value="Гурзуфская">Гурзуфская</option>
								<option value="Заречное">Заречное</option>
								<option value="Киевская">Киевская</option>
								<option value="Никанорова">Никанорова</option>
							</select>
						</div>
						` : `
						${userAdditionalStore || userAdditionalStore2 ? `
						<select id="expiredStore" class="form-input" style="margin-bottom: 1rem;">
							<option value="${userStore}">${userStore}</option>
							${userAdditionalStore ? `<option value="${userAdditionalStore}">${userAdditionalStore}</option>` : ''}
							${userAdditionalStore2 ? `<option value="${userAdditionalStore2}">${userAdditionalStore2}</option>` : ''}
						</select>
						` : `
						<input type="hidden" id="expiredStore" value="${userStore}">
						<p style="color: var(--text-secondary); margin-bottom: 1rem;"><i class="fas fa-store"></i> Магазин: <strong>${userStore}</strong></p>
						`}
						`}
						
						<div id="expiredProductsContainer">
							${Array.from({length: 8}, (_, i) => `
								<div class="expired-product-row" style="display: grid; grid-template-columns: 2fr 1fr 1fr 1.5fr 50px; gap: 0.5rem; margin-bottom: 0.5rem; align-items: center;">
									<input type="text" class="form-input expired-name" placeholder="Наименование товара">
									<input type="date" class="form-input expired-date">
									<input type="number" class="form-input expired-quantity" placeholder="Кол-во" min="1" value="1">
									<input type="text" class="form-input expired-comment" placeholder="Комментарий (для менеджеров)">
									<button type="button" class="btn btn-danger" style="padding: 0.5rem;" onclick="removeExpiredRow(this)" title="Удалить строку">
										<i class="fas fa-times"></i>
									</button>
								</div>
							`).join('')}
						</div>
						
						<div style="display: flex; gap: 1rem; margin-top: 1rem;">
							<button class="btn btn-secondary" onclick="addExpiredRow()">
								<i class="fas fa-plus"></i> Добавить строку
							</button>
							<button class="btn btn-success" onclick="saveExpiredProducts()">
								<i class="fas fa-save"></i> Сохранить товары
							</button>
						</div>
					</div>
					
					<div class="filters" style="margin-bottom: 1rem;">
						${isManager ? `
						<div class="filter-row">
							<div class="form-group">
								<label class="form-label">Фильтр по магазину</label>
								<select id="filterExpiredStore" class="form-input" onchange="filterExpiredProducts()">
									<option value="">Все магазины</option>
									<option value="Астраханская">Астраханская</option>
									<option value="Богдановка">Богдановка</option>
									<option value="Грэс">Грэс</option>
									<option value="Гурзуфская">Гурзуфская</option>
									<option value="Заречное">Заречное</option>
									<option value="Киевская">Киевская</option>
									<option value="Никанорова">Никанорова</option>
								</select>
							</div>
						` : `
						${userAdditionalStore || userAdditionalStore2 ? `
						<select id="filterExpiredStore" class="form-input" onchange="filterExpiredProducts()">
							<option value="${userStore}">${userStore}</option>
							${userAdditionalStore ? `<option value="${userAdditionalStore}">${userAdditionalStore}</option>` : ''}
							${userAdditionalStore2 ? `<option value="${userAdditionalStore2}">${userAdditionalStore2}</option>` : ''}
						</select>
						` : `
						<input type="hidden" id="filterExpiredStore" value="${userStore}">
						<p style="color: var(--text-secondary);"><i class="fas fa-store"></i> Магазин: <strong>${userStore}</strong></p>
						`}
						`}
						${isManager ? `
							<div class="form-group" style="align-self: flex-end;">
								<button class="btn btn-primary" onclick="filterExpiredProducts()">
									<i class="fas fa-filter"></i> Применить
								</button>
							</div>
							` : ''}
						</div>
						<div style="margin-bottom: 1rem; display: flex; gap: 1rem; flex-wrap: wrap;">
							<button class="btn btn-secondary" onclick="sortExpiredProducts('expiry_date')">
								<i class="fas fa-sort-amount-down"></i> По сроку годности
							</button>
							<button class="btn btn-secondary" onclick="sortExpiredProducts('name')">
								<i class="fas fa-sort-alpha-down"></i> По наименованию
							</button>
						</div>
					</div>
					
					<div class="table-container">
						<table>
							<thead>
								<tr>
									<th>Магазин</th>
									<th>Код товара</th>
									<th>Наименование</th>
									<th>Срок годности</th>
									<th>Количество</th>
									${isManager ? '<th>Комментарий</th>' : ''}
									<th>Добавлено</th>
									<th colspan="2">Действия</th>
								</tr>
							</thead>
							<tbody id="expiredProductsTableBody">
								<tr>
									<td colspan="8" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
										Загрузка данных...
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			`;
			
			loadExpiredProductsTable();
		}
		
		// Загрузить страницу ПЭТ заявок
		function loadPetOrder() {
			const mainContent = document.getElementById('main-content');
			const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;
			
			mainContent.innerHTML = `
				<div class="header">
					<h1>Заявка на ПЭТ тару</h1>
					<p>Заказ бутылок 0.5л, 1л, 1.5л для розлива</p>
				</div>
				
				<div class="card">
					<h2 class="card-title"><i class="fas fa-shopping-cart"></i> Оформить заявку</h2>
					<form id="petOrderForm">
						<div class="form-row">
							<div class="form-group">
								<label class="form-label">Магазин</label>
								<select name="store" id="petStore" class="form-input" required ${isManager ? '' : 'disabled'}>
									<option value="">Выберите магазин</option>
									<option value="Астраханская">Астраханская</option>
									<option value="Богдановка">Богдановка</option>
									<option value="Грэс">Грэс</option>
									<option value="Гурзуфская">Гурзуфская</option>
									<option value="Заречное">Заречное</option>
									<option value="Киевская">Киевская</option>
									<option value="Никанорова">Никанорова</option>
								</select>
							</div>
						</div>
						
						<div class="report-form">
							<div class="form-section">
								<h3><i class="fas fa-wine-bottle"></i> ПЭТ бутылки</h3>
								<div class="form-group">
									<label class="form-label">0.5 литра (уп.)</label>
									<input type="number" name="size_05" id="petSize05" class="form-input" min="0" max="10" step="1" placeholder="0">
								</div>
								<div class="form-group">
									<label class="form-label">1 литр (уп.)</label>
									<input type="number" name="size_1" id="petSize1" class="form-input" min="0" max="10" step="1" placeholder="0">
								</div>
								<div class="form-group">
									<label class="form-label">1.5 литра (уп.)</label>
									<input type="number" name="size_15" id="petSize15" class="form-input" min="0" max="10" step="1" placeholder="0">
								</div>
							</div>
						</div>
						
						<div class="form-actions">
							<button type="submit" class="btn btn-success">
								<i class="fas fa-save"></i> Сохранить заявку
							</button>
						</div>
					</form>
				</div>
				
				<div class="card">
					<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
						<h2 class="card-title"><i class="fas fa-history"></i> История заявок</h2>
						<button class="btn btn-secondary" onclick="loadPetOrderHistory()">
							<i class="fas fa-sync"></i> Обновить
						</button>
					</div>
					
					<div class="table-container">
						<table id="petOrdersTable">
							<thead>
								<tr>
									<th>Дата</th>
									<th>Магазин</th>
									<th>0.5л</th>
									<th>1л</th>
									<th>1.5л</th>
									<th>Сотрудник</th>
									<th>Статус</th>
									${isManager ? '<th>Действия</th>' : ''}
								</tr>
							</thead>
							<tbody id="petOrdersBody">
								<tr>
									<td colspan="${isManager ? 8 : 7}" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
										Загрузка данных...
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>
			`;
			
			// Загружаем текущую неотправленную заявку
			loadCurrentPetOrder();
			
			// Для продавцов - сначала определяем магазин, потом загружаем историю
			if (!isManager) {
				document.getElementById('petStore').value = '<?php echo $user['store']; ?>';
				// Даём время на установку значения
				setTimeout(function() {
					loadPetOrderHistory();
				}, 100);
			} else {
				// Загружаем историю заявок
				loadPetOrderHistory();
			}
			
			// Обработчик формы
			const form = document.getElementById('petOrderForm');
			form.addEventListener('submit', function(e) {
				e.preventDefault();
				savePetOrder();
			});
			
			// Для продавцов - определяем магазин по IP
			if (!isManager) {
				document.getElementById('petStore').value = '<?php echo $user['store']; ?>';
			} else {
				// Для менеджеров - обработчик смены магазина
				document.getElementById('petStore').addEventListener('change', function() {
					loadCurrentPetOrder();
				});
			}
		}

		// Загрузить текущую неотправленную заявку
		function loadCurrentPetOrder() {
			const store = document.getElementById('petStore').value;
			if (!store) return;
			
			fetch(`ajax.php?action=get_pet_orders&store=${encodeURIComponent(store)}&status=pending`)
				.then(response => response.json())
				.then(data => {
					if (data.success && data.order) {
						document.getElementById('petSize05').value = data.order.size_05 || '';
						document.getElementById('petSize1').value = data.order.size_1 || '';
						document.getElementById('petSize15').value = data.order.size_15 || '';
					} else {
						// Оставляем поля пустыми, а не 0
						document.getElementById('petSize05').value = '';
						document.getElementById('petSize1').value = '';
						document.getElementById('petSize15').value = '';
					}
				})
				.catch(error => {
					console.error('Ошибка:', error);
				});
		}

		// Сохранить заявку на ПЭТ
		function savePetOrder() {
			const store = document.getElementById('petStore').value;
			if (!store) {
				showNotification('Выберите магазин', 'error');
				return;
			}
			
			// Получаем значения
			let size05 = parseInt(document.getElementById('petSize05').value) || 0;
			let size1 = parseInt(document.getElementById('petSize1').value) || 0;
			let size15 = parseInt(document.getElementById('petSize15').value) || 0;
			
			// Проверка: если все значения равны 0, не сохраняем
			if (size05 === 0 && size1 === 0 && size15 === 0) {
				showNotification('Укажите хотя бы одну позицию для заказа', 'error');
				return;
			}
			
			// Проверяем, что значения не больше 10
			if (size05 > 10) {
				showNotification('0.5л: заявка только упаковками (макс. 10 упаковок)!', 'error');
				document.getElementById('petSize05').value = '';
				return;
			}
			if (size1 > 10) {
				showNotification('1л: заявка только упаковками (макс. 10 упаковок)!', 'error');
				document.getElementById('petSize1').value = '';
				return;
			}
			if (size15 > 10) {
				showNotification('1.5л: заявка только упаковками (макс. 10 упаковок)!', 'error');
				document.getElementById('petSize15').value = '';
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'save_pet_order');
			formData.append('store', store);
			formData.append('size_05', size05);
			formData.append('size_1', size1);
			formData.append('size_15', size15);
			
			// Если редактируем существующую заявку
			if (window.currentEditOrderId) {
				formData.append('order_id', window.currentEditOrderId);
			}
			
			const submitBtn = document.querySelector('#petOrderForm button[type="submit"]');
			const originalText = submitBtn.innerHTML;
			submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
			submitBtn.disabled = true;
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					// Сбрасываем режим редактирования
					window.currentEditOrderId = null;
					submitBtn.innerHTML = '<i class="fas fa-save"></i> Сохранить заявку';
					loadPetOrderHistory();
					// Очищаем форму
					document.getElementById('petSize05').value = '';
					document.getElementById('petSize1').value = '';
					document.getElementById('petSize15').value = '';
				} else {
					showNotification(data.error, 'error');
				}
			})
			.catch(error => {
				console.error('Ошибка:', error);
				showNotification('Ошибка при сохранении: ' + error.message, 'error');
			})
			.finally(() => {
				submitBtn.innerHTML = originalText;
				submitBtn.disabled = false;
			});
		}

		// Загрузить историю заявок
		function loadPetOrderHistory() {
			const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;
			const store = document.getElementById('petStore')?.value || '';
			
			let url = 'ajax.php?action=get_all_pet_orders';
			
			fetch(url)
				.then(response => response.json())
				.then(data => {
					if (!data.success) {
						showNotification(data.error, 'error');
						return;
					}
					
					const tbody = document.getElementById('petOrdersBody');
					
					if (!data.orders || data.orders.length === 0) {
						tbody.innerHTML = `
							<tr>
								<td colspan="${isManager ? 8 : 7}" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
									Нет отправленных заявок
								</td>
							</tr>
						`;
						return;
					}
					
					let html = '';
					data.orders.forEach(order => {
						const statusBadge = order.status === 'sent' 
							? '<span class="badge badge-success">Заявка отправлена</span>' 
							: '<span class="badge badge-warning">Заявка в обработке</span>';
						
						// Кнопка удаления только для неотправленных заявок
						let actionsHtml = '';
						if (order.status === 'pending') {
							actionsHtml = `
								<td style="white-space: nowrap;">
									<button class="btn btn-danger" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center;" onclick="deletePetOrder(${order.id})" title="Удалить">
										<i class="fas fa-trash"></i>
									</button>
								</td>
							`;
						} else {
							actionsHtml = '<td>-</td>';
						}
						
						html += `
							<tr>
								<td style="white-space: nowrap;">${formatDate(order.order_date)}</td>
								<td>${order.store}</td>
								<td>${order.size_05 || 0}</td>
								<td>${order.size_1 || 0}</td>
								<td>${order.size_15 || 0}</td>
								<td>${order.employee_name || '-'}</td>
								<td>${statusBadge}</td>
								${actionsHtml}
							</tr>
						`;
					});
					
					tbody.innerHTML = html;
				})
				.catch(error => {
					console.error('Ошибка:', error);
					showNotification('Ошибка загрузки истории', 'error');
				});
		}
		// Удалить заявку на ПЭТ
		function deletePetOrder(orderId) {
			if (!confirm('Удалить эту заявку? Действие необратимо.')) {
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'delete_pet_order');
			formData.append('order_id', orderId);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					loadPetOrderHistory();
				} else {
					showNotification(data.error, 'error');
				}
			})
			.catch(error => {
				showNotification('Ошибка при удалении', 'error');
			});
		}
		
		function toggleAddProducts() {
			const addSection = document.getElementById('addProductsSection');
			const toggleBtn = document.getElementById('toggleAddProductsBtn');
			
			if (addSection.style.display === 'none') {
				addSection.style.display = 'block';
				toggleBtn.innerHTML = '<i class="fas fa-minus"></i> Скрыть добавление';
			} else {
				addSection.style.display = 'none';
				toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Добавить товары';
			}
		}

		function addExpiredRow() {
			const container = document.getElementById('expiredProductsContainer');
			const rowDiv = document.createElement('div');
			rowDiv.className = 'expired-product-row';
			rowDiv.style = 'display: grid; grid-template-columns: 2fr 1fr 1fr 1.5fr 50px; gap: 0.5rem; margin-bottom: 0.5rem; align-items: center;';
			
			rowDiv.innerHTML = `
				<input type="text" class="form-input expired-name" placeholder="Наименование товара">
				<input type="date" class="form-input expired-date">
				<input type="number" class="form-input expired-quantity" placeholder="Кол-во" min="1" value="1">
				<input type="text" class="form-input expired-comment" placeholder="Комментарий (для менеджеров)">
				<button type="button" class="btn btn-danger" style="padding: 0.5rem;" onclick="removeExpiredRow(this)" title="Удалить строку">
					<i class="fas fa-times"></i>
				</button>
			`;
			
			container.appendChild(rowDiv);
		}

		function removeExpiredRow(button) {
			const rows = document.querySelectorAll('.expired-product-row');
			if (rows.length > 1) {
				button.closest('.expired-product-row').remove();
			} else {
				showNotification('Должна быть хотя бы одна строка', 'warning');
			}
		}

		function saveExpiredProducts() {
			const store = document.getElementById('expiredStore').value;
			
			if (!store) {
				showNotification('Выберите магазин', 'error');
				return;
			}
			
			const products = [];
			const rows = document.querySelectorAll('.expired-product-row');
			
			rows.forEach(row => {
				const name = row.querySelector('.expired-name').value.trim();
				const date = row.querySelector('.expired-date').value;
				const quantity = row.querySelector('.expired-quantity').value;
				
				// Пропускаем строки где не заполнено наименование
				if (!name) {
					return;
				}
				
				// Проверяем что дата и количество заполнены если есть наименование
				if (!date) {
					showNotification('Заполните дату для товара: ' + name, 'error');
					return;
				}
				
				if (!quantity || quantity <= 0) {
					showNotification('Укажите количество для товара: ' + name, 'error');
					return;
				}
				
				const comment = row.querySelector('.expired-comment').value.trim();
				products.push({
					name: name,
					expiry_date: date,
					quantity: quantity,
					comment: comment
				});
			});
			
			if (products.length === 0) {
				showNotification('Нет товаров для сохранения', 'error');
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'add_expired_products');
			formData.append('store', store);
			formData.append('products', JSON.stringify(products));
			
			// Показываем кнопку загрузки
			const saveBtn = document.querySelector('button[onclick="saveExpiredProducts()"]');
			const originalText = saveBtn.innerHTML;
			saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
			saveBtn.disabled = true;
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => {
				if (!response.ok) {
					throw new Error('Ошибка сети: ' + response.status);
				}
				return response.json();
			})
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					// Сворачиваем секцию добавления товаров
					const addSection = document.getElementById('addProductsSection');
					if (addSection) {
						addSection.style.display = 'none';
						const toggleBtn = document.getElementById('toggleAddProductsBtn');
						if (toggleBtn) {
							toggleBtn.innerHTML = '<i class="fas fa-plus"></i> Добавить товары';
						}
					}
					// Очищаем только заполненные поля
					rows.forEach(row => {
						const name = row.querySelector('.expired-name').value.trim();
						if (name) {
							row.querySelector('.expired-name').value = '';
							row.querySelector('.expired-date').value = '';
							row.querySelector('.expired-quantity').value = '1';
						}
					});
					loadExpiredProductsTable();
				} else {
					showNotification(data.error || 'Ошибка сохранения', 'error');
				}
			})
			.catch(error => {
				console.error('Ошибка:', error);
				showNotification('Ошибка при сохранении: ' + error.message, 'error');
			})
			.finally(() => {
				saveBtn.innerHTML = originalText;
				saveBtn.disabled = false;
			});
		}

		function loadExpiredProductsTable(sort = 'expiry_date') {
			const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;
			const store = document.getElementById('filterExpiredStore')?.value || '';
			
			let url = `ajax.php?action=get_expired_products&sort=${sort}`;
			if (store) {
				url += `&store=${encodeURIComponent(store)}`;
			}
			
			fetch(url)
				.then(response => response.json())
				.then(data => {
					if (!data.success) {
						showNotification(data.error || 'Ошибка загрузки', 'error');
						return;
					}
					
					const tbody = document.getElementById('expiredProductsTableBody');
					const today = new Date();
					today.setHours(0, 0, 0, 0);
					
					let html = '';
					
					// Секция 1: Товары с истекающим сроком годности (ещё не просрочены)
					if (data.expiring_products && data.expiring_products.length > 0) {
						html += `
							<tr style="background: #f8fafc;">
								<td colspan="${isManager ? 9 : 8}" style="padding: 1rem; font-weight: 600; color: var(--text-secondary); border-bottom: 2px solid var(--border);">
									<i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i> 
									Товары с истекающим сроком годности
								</td>
							</tr>
						`;
						
						data.expiring_products.forEach(product => {
							const expiryDate = new Date(product.expiry_date);
							const daysLeft = Math.ceil((expiryDate - today) / (1000 * 60 * 60 * 24));
							
							let rowStyle = '';
							if (daysLeft <= 7) {
								rowStyle = 'background: #fee2e2;'; // Истекает через неделю - желтый
							} else if (daysLeft <= 14) {
								rowStyle = 'background: #fef3c7;'; // Истекает через месяц - голубой
							} else if (daysLeft <= 30) {
								rowStyle = 'background: #dbeafe;'; // Истекает через месяц - голубой
							}
							
							html += generateProductRow(product, daysLeft, rowStyle, false, isManager);
						});
					}
					
					// Секция 2: Уже просроченные товары
					if (data.expired_products && data.expired_products.length > 0) {
						html += `
							<tr style="background: #f8fafc;">
								<td colspan="${isManager ? 9 : 8}" style="padding: 1rem; font-weight: 600; color: var(--error); border-bottom: 2px solid var(--border); border-top: 3px solid var(--error);">
									<i class="fas fa-times-circle" style="color: var(--error);"></i> 
									Просроченные товары (${data.expired_products.length})
								</td>
							</tr>
						`;
						
						data.expired_products.forEach(product => {
							const expiryDate = new Date(product.expiry_date);
							const daysOverdue = Math.ceil((today - expiryDate) / (1000 * 60 * 60 * 24));
							
							let rowStyle = 'background: #dddddd;';
							
							html += generateProductRow(product, -daysOverdue, rowStyle, true, isManager);
						});
					}
					
					// Если нет ни одной группы товаров
					if ((!data.expiring_products || data.expiring_products.length === 0) && 
						(!data.expired_products || data.expired_products.length === 0)) {
						html = `
							<tr>
								<td colspan="${isManager ? 9 : 8}" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
									<i class="fas fa-check-circle" style="color: var(--success); font-size: 1.5rem;"></i>
									<br>Нет товаров с истекающим сроком годности
								</td>
							</tr>
						`;
					}
					
					tbody.innerHTML = html;
				})
				.catch(error => {
					showNotification('Ошибка при загрузке', 'error');
				});
		}

		// Вспомогательная функция для генерации строки товара
		function generateProductRow(product, daysDiff, rowStyle, isExpired = false, isManager = false) {
			let daysText = '';
			let daysColor = '';
			
			if (isExpired) {
				const daysOverdue = Math.abs(daysDiff);
				if (daysOverdue === 0) {
					daysText = 'Истекает сегодня';
					daysColor = 'var(--error)';
				} else {
					const dayWord = getDayWord(daysOverdue);
					daysText = `Просрочен на ${daysOverdue} ${dayWord}`;
					daysColor = 'var(--error)';
				}
			} else {
				if (daysDiff === 0) {
					daysText = 'Истекает сегодня';
					daysColor = 'var(--warning)';
				} else if (daysDiff === 1) {
					daysText = 'Истекает завтра';
					daysColor = 'var(--warning)';
				} else {
					const dayWord = getDayWord(daysDiff);
					daysText = `Осталось ${daysDiff} ${dayWord}`;
					daysColor = daysDiff <= 7 ? 'var(--error)' : 'var(--text-secondary)';
				}
			}
			
			return `
				<tr style="${rowStyle}" onmouseover="this.style.backgroundColor='#e2e8f0'" onmouseout="this.style.backgroundColor='${rowStyle === 'background: #dddddd;' ? '#dddddd' : (rowStyle.includes('#fee2e2') ? '#fee2e2' : (rowStyle.includes('#fef3c7') ? '#fef3c7' : (rowStyle.includes('#dbeafe') ? '#dbeafe' : '')))}'">
					<td>${product.store}</td>
					<td>${product.product_kod || '-'}</td>
					<td>
						<span style="font-weight: 500;">${product.product_name}</span>
						<br>
						<span style="color: ${daysColor}; font-size: 0.75rem;">
							<i class="fas ${isExpired ? 'fa-times-circle' : 'fa-clock'}"></i> 
							${daysText}
						</span>
					</td>
					<td style="white-space: nowrap;">${formatDate(product.expiry_date)}</td>
					<td style="cursor: pointer;" onclick="editQuantityInline(${product.id}, ${product.quantity})">
						<span class="badge ${isExpired ? 'badge-error' : 'badge-warning2'}">
							${product.quantity} шт.
						</span>
					</td>
					${isManager ? `
						<td style="max-width: 200px; word-break: break-word; cursor: pointer;" onclick="editCommentInline(${product.id}, this.innerText.trim() === '-' ? '' : this.innerText.trim())">
							${product.comment || '-'}
						</td>
						` : ''}
					<td style="font-size: 0.75rem;">${formatDate(product.created_at)}<br>${product.created_by_name || 'Система'}</td>
					<td>
						<button class="btn btn-secondary" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="editExpiredProduct(${product.id})">
							<i class="fas fa-edit"></i>
						</button>
					</td>
					<td>
						<button class="btn btn-danger" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="deleteExpiredProduct(${product.id})">
							<i class="fas fa-trash"></i>
						</button>
					</td>
				</tr>
			`;
		}

		// Вспомогательная функция для склонения слова "день"
		function getDayWord(number) {
			const lastDigit = number % 10;
			const lastTwoDigits = number % 100;
			
			if (lastTwoDigits >= 11 && lastTwoDigits <= 19) {
				return 'дней';
			}
			
			if (lastDigit === 1) {
				return 'день';
			}
			
			if (lastDigit >= 2 && lastDigit <= 4) {
				return 'дня';
			}
			
			return 'дней';
		}

		function filterExpiredProducts() {
			loadExpiredProductsTable();
		}

		function sortExpiredProducts(sort) {
			loadExpiredProductsTable(sort);
		}

		function deleteExpiredProduct(productId) {
			if (!confirm('Удалить этот товар из просрочки?')) {
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'delete_expired_product');
			formData.append('product_id', productId);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					loadExpiredProductsTable();
				} else {
					showNotification(data.error, 'error');
				}
			})
			.catch(error => {
				showNotification('Ошибка при удалении', 'error');
			});
		}
		
		function editCommentInline(productId, currentComment) {
			// Создаем модальное окно для редактирования комментария
			const modalHtml = `
				<div class="modal" id="editCommentModal" style="display: flex;">
					<div class="modal-content" style="max-width: 500px;">
						<div class="modal-header">
							<h3>Редактировать комментарий</h3>
							<button class="close-modal" onclick="closeModal('editCommentModal')">&times;</button>
						</div>
						<div class="modal-body">
							<form id="editCommentForm">
								<input type="hidden" name="product_id" value="${productId}">
								<div class="form-group">
									<label class="form-label">Комментарий</label>
									<textarea name="comment" id="commentTextarea" class="form-input" rows="4" placeholder="Введите комментарий">${currentComment.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</textarea>
								</div>
								<div class="form-actions" style="display: flex; gap: 1rem; margin-top: 1rem;">
									<button type="button" class="btn btn-warning" onclick="clearCommentTextarea()" style="background: #f59e0b;">
										<i class="fas fa-eraser"></i> Очистить
									</button>
									<button type="submit" class="btn btn-success">
										<i class="fas fa-save"></i> Сохранить
									</button>
									<button type="button" class="btn btn-secondary" onclick="closeModal('editCommentModal')">
										Отмена
									</button>
								</div>
							</form>
						</div>
					</div>
				</div>
			`;
			
			// Удаляем существующее модальное окно если есть
			const existingModal = document.getElementById('editCommentModal');
			if (existingModal) {
				existingModal.remove();
			}
			
			document.body.insertAdjacentHTML('beforeend', modalHtml);
			
			// Обработчик формы
			document.getElementById('editCommentForm').addEventListener('submit', function(e) {
				e.preventDefault();
				
				const formData = new FormData(this);
				formData.append('action', 'update_comment_only');
				
				const submitBtn = this.querySelector('button[type="submit"]');
				const originalText = submitBtn.innerHTML;
				submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
				submitBtn.disabled = true;
				
				fetch('ajax.php', {
					method: 'POST',
					body: formData
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						showNotification('Комментарий обновлён', 'success');
						closeModal('editCommentModal');
						loadExpiredProductsTable(); // Обновляем таблицу
					} else {
						showNotification(data.error || 'Ошибка сохранения', 'error');
					}
				})
				.catch(error => {
					showNotification('Ошибка при сохранении', 'error');
				})
				.finally(() => {
					submitBtn.innerHTML = originalText;
					submitBtn.disabled = false;
				});
			});
		}
		
		function editQuantityInline(productId, currentQuantity) {
			// Создаем модальное окно для редактирования количества
			const modalHtml = `
				<div class="modal" id="editQuantityModal" style="display: flex;">
					<div class="modal-content" style="max-width: 500px;">
						<div class="modal-header">
							<h3>Редактировать количество</h3>
							<button class="close-modal" onclick="closeModal('editQuantityModal')">&times;</button>
						</div>
						<div class="modal-body">
							<form id="editQuantityForm">
								<input type="hidden" name="product_id" value="${productId}">
								<div class="form-group">
									<label class="form-label">Количество (шт.)</label>
									<input type="number" name="quantity" id="quantityInput" class="form-input" min="1" step="1" value="${currentQuantity}" required autocomplete="off">
								</div>
								<div class="form-actions" style="display: flex; gap: 1rem; margin-top: 1rem;">
									<button type="button" class="btn btn-warning" onclick="clearQuantityInput()" style="background: #f59e0b;">
										<i class="fas fa-eraser"></i> Очистить
									</button>
									<button type="submit" class="btn btn-success">
										<i class="fas fa-save"></i> Сохранить
									</button>
									<button type="button" class="btn btn-secondary" onclick="closeModal('editQuantityModal')">
										Отмена
									</button>
								</div>
							</form>
						</div>
					</div>
				</div>
			`;
			
			// Удаляем существующее модальное окно если есть
			const existingModal = document.getElementById('editQuantityModal');
			if (existingModal) {
				existingModal.remove();
			}
			
			document.body.insertAdjacentHTML('beforeend', modalHtml);
			
			// Обработчик формы
			document.getElementById('editQuantityForm').addEventListener('submit', function(e) {
				e.preventDefault();
				
				const formData = new FormData(this);
				formData.append('action', 'update_quantity_only');
				
				const submitBtn = this.querySelector('button[type="submit"]');
				const originalText = submitBtn.innerHTML;
				submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
				submitBtn.disabled = true;
				
				fetch('ajax.php', {
					method: 'POST',
					body: formData
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						showNotification('Количество обновлено', 'success');
						closeModal('editQuantityModal');
						loadExpiredProductsTable(); // Обновляем таблицу
					} else {
						showNotification(data.error || 'Ошибка сохранения', 'error');
					}
				})
				.catch(error => {
					showNotification('Ошибка при сохранении', 'error');
				})
				.finally(() => {
					submitBtn.innerHTML = originalText;
					submitBtn.disabled = false;
				});
			});
		}
		
		function clearCommentTextarea() {
			const textarea = document.getElementById('commentTextarea');
			if (textarea) {
				textarea.value = '';
			}
		}
		
		function clearQuantityInput() {
			const input = document.getElementById('quantityInput');
			if (input) {
				input.value = '';
			}
		}
		
		function editExpiredProduct(productId) {
			fetch(`ajax.php?action=get_expired_products`)
				.then(response => response.json())
				.then(data => {
					if (data.success && data.products) {
						const product = data.products.find(p => p.id == productId);
						if (!product) {
							showNotification('Товар не найден', 'error');
							return;
						}
						
						const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;
						
						const modalHtml = `
							<div class="modal" id="editExpiredProductModal" style="display: flex;">
								<div class="modal-content" style="max-width: 600px;">
									<div class="modal-header">
										<h3>Редактировать товар</h3>
										<button class="close-modal" onclick="closeModal('editExpiredProductModal')">&times;</button>
									</div>
									<div class="modal-body">
										<form id="editExpiredProductForm">
											<input type="hidden" name="product_id" value="${product.id}">
											
											<div class="form-group">
												<label class="form-label">Магазин</label>
												<select name="store" id="editExpiredStore" class="form-input" required>
													<option value="">Выберите магазин</option>
													<option value="Астраханская" ${product.store === 'Астраханская' ? 'selected' : ''}>Астраханская</option>
													<option value="Богдановка" ${product.store === 'Богдановка' ? 'selected' : ''}>Богдановка</option>
													<option value="Грэс" ${product.store === 'Грэс' ? 'selected' : ''}>Грэс</option>
													<option value="Гурзуфская" ${product.store === 'Гурзуфская' ? 'selected' : ''}>Гурзуфская</option>
													<option value="Заречное" ${product.store === 'Заречное' ? 'selected' : ''}>Заречное</option>
													<option value="Киевская" ${product.store === 'Киевская' ? 'selected' : ''}>Киевская</option>
													<option value="Никанорова" ${product.store === 'Никанорова' ? 'selected' : ''}>Никанорова</option>
												</select>
											</div>
											
											<div class="form-group">
												<label class="form-label">Наименование</label>
												<input type="text" name="product_name" class="form-input" value="${product.product_name}" required>
											</div>
											
											<div class="form-row">
												<div class="form-group">
													<label class="form-label">Срок годности</label>
													<input type="date" name="expiry_date" class="form-input" value="${product.expiry_date}" required>
												</div>
												<div class="form-group">
													<label class="form-label">Количество</label>
													<input type="number" name="quantity" class="form-input" value="${product.quantity}" min="1" required>
												</div>
												${isManager ? `
												<div class="form-group">
													<label class="form-label">Комментарий</label>
													<textarea name="comment" class="form-input" rows="3" placeholder="Комментарий">${product.comment || ''}</textarea>
												</div>
												` : ''}
											</div>
											
											<div class="form-actions">
												<button type="submit" class="btn btn-success">
													<i class="fas fa-save"></i> Сохранить
												</button>
												<button type="button" class="btn btn-secondary" onclick="closeModal('editExpiredProductModal')">
													Отмена
												</button>
											</div>
										</form>
									</div>
								</div>
							</div>
						`;
						
						// Удаляем существующее модальное окно
						const existingModal = document.getElementById('editExpiredProductModal');
						if (existingModal) existingModal.remove();
						
						document.body.insertAdjacentHTML('beforeend', modalHtml);
						
						// Обработчик формы
						document.getElementById('editExpiredProductForm').addEventListener('submit', function(e) {
							e.preventDefault();
							
							const formData = new FormData(this);
							formData.append('action', 'update_expired_product');
							
							const submitBtn = this.querySelector('button[type="submit"]');
							const originalText = submitBtn.innerHTML;
							submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
							submitBtn.disabled = true;
							
							fetch('ajax.php', {
								method: 'POST',
								body: formData
							})
							.then(response => response.json())
							.then(data => {
								if (data.success) {
									showNotification(data.message, 'success');
									closeModal('editExpiredProductModal');
									loadExpiredProductsTable();
								} else {
									showNotification(data.error, 'error');
								}
							})
							.catch(error => {
								showNotification('Ошибка при сохранении', 'error');
							})
							.finally(() => {
								submitBtn.innerHTML = originalText;
								submitBtn.disabled = false;
							});
						});
					}
				});
		}

		function loadLateEmployees() {
			fetch('ajax.php?action=get_late_records')
				.then(response => response.json())
				.then(data => {
					const employeeSelect = document.getElementById('lateEmployee');
					const filterSelect = document.getElementById('filterLateEmployee');
					
					if (data.employees) {
						data.employees.forEach(employee => {
							const option = document.createElement('option');
							option.value = employee.id;
							option.textContent = `${employee.last_name} ${employee.first_name}`;
							
							const filterOption = option.cloneNode(true);
							
							employeeSelect.appendChild(option);
							filterSelect.appendChild(filterOption);
						});
					}
				});
		}

		function loadLateRecords() {
			const month = document.getElementById('filterLateMonth')?.value || new Date().getMonth() + 1;
			const year = document.getElementById('filterLateYear')?.value || new Date().getFullYear();
			const store = document.getElementById('filterLateStore')?.value || '';
			const employee_id = document.getElementById('filterLateEmployee')?.value || '';
			
			let url = `ajax.php?action=get_late_records&month=${month}&year=${year}`;
			if (store) url += `&store=${encodeURIComponent(store)}`;
			if (employee_id) url += `&employee_id=${employee_id}`;
			
			fetch(url)
				.then(response => response.json())
				.then(data => {
					const tbody = document.getElementById('lateRecordsBody');
					
					if (!data.records || data.records.length === 0) {
						tbody.innerHTML = `
							<tr>
								<td colspan="10" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
									Нет записей об опозданиях за выбранный период
								</td>
							</tr>
						`;
						return;
					}
					
					let html = '';
					data.records.forEach(record => {
						html += `
							<tr>
								<td style="white-space: nowrap;">${formatDate(record.work_date)}</td>
								<td>${record.employee_name || 'Не указан'}</td>
								<td>${record.store || 'Не указан'}</td>
								<td>${record.arrival_time}</td>
								<td>${record.departure_time || '-'}</td>
								<td style="max-width: 200px;">${record.late_reason || '-'}</td>
								<td>
									<span class="badge ${record.is_excused ? 'badge-info' : ''}">
										${record.is_excused ? 'Уважительное' : ''}
									</span>
								</td>
								<td>${record.created_first_name ? `${record.created_last_name} ${record.created_first_name.charAt(0)}.` : 'Система'}</td>
								<td>
									<button class="btn btn-secondary" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="editLateRecord(${record.id})">
										<i class="fas fa-edit"></i>
									</button>
								</td>
								<td>
									<button class="btn btn-danger" style="width: 32px; height: 32px; padding: 0; border-radius: 6px; display: flex; align-items: center; justify-content: center;" onclick="deleteLateRecord(${record.id})">
										<i class="fas fa-trash"></i>
									</button>
								</td>
							</tr>
						`;
					});
					
					tbody.innerHTML = html;
				});
		}
		
		// Показать статистику сотрудника
		function showEmployeeStats(employeeId) {
			fetch(`ajax.php?action=get_employee_stats&employee_id=${employeeId}`)
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						const employee = data.employee;
						const stats = data.stats;
						
						// Форматируем валюту
						const formatCurrency = (num) => new Intl.NumberFormat('ru-RU').format(num) + ' ₽';
						
						// Создаем модальное окно
						const modalHtml = `
							<div class="modal" id="employeeStatsModal" style="display: flex;">
								<div class="modal-content" style="max-width: 800px;">
									<div class="modal-header">
										<h3>Статистика сотрудника</h3>
										<button class="close-modal" onclick="closeModal('employeeStatsModal')">&times;</button>
									</div>
									<div class="modal-body">
										<!-- Информация о сотруднике -->
										<div style="display: flex; align-items: center; gap: 1rem; margin-bottom: 2rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border);">
											<div class="user-avatar" style="width: 60px; height: 60px; font-size: 1.25rem;">
												<img src="employees/${employee.id}.jpg" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;" onerror="this.style.display='none'; this.nextSibling.style.display='flex';" alt="Фото">
												<div style="width: 100%; height: 100%; display: none; align-items: center; justify-content: center; background: linear-gradient(135deg, var(--primary), var(--accent)); border-radius: 50%;">
													${employee.name.split(' ').map(n => n.charAt(0)).join('')}
												</div>
											</div>
											<div>
												<h2 style="margin-bottom: 0.25rem;">${employee.name}</h2>
												<div style="color: var(--text-secondary);">
													<div>${employee.store} • ${employee.role === 'employee' ? 'Продавец' : employee.role === 'manager' ? 'Менеджер' : employee.role === 'deputy' ? 'Заместитель' : 'Директор'}</div>
													<div>${employee.phone}</div>
												</div>
											</div>
										</div>
										
										<h3 style="margin-bottom: 1rem; color: var(--text-secondary);">
											<i class="fas fa-chart-line"></i> Статистика за ${stats.month_name} ${stats.current_year}
										</h3>
										
										<!-- Дополнительная информация -->
										<div style="background: var(--bg); padding: 1.5rem; border-radius: 8px; margin-top: 1rem;">
											<h4 style="margin-bottom: 1rem; color: var(--text-secondary);">
												<i class="fas fa-info-circle"></i> Пояснение к статистике
											</h4>
											<ul style="color: var(--text-secondary); padding-left: 1.5rem; margin: 0;">
												<li>Опоздание считается при открытии магазина после 9:59</li>
												<li>Для получения +7% премии нужно открывать магазин до 9:45</li>
												<li>Каждое опоздание снижает процент премии на 7%</li>
												<li style="color:red">Если за месяц было 3 и более опозданий, то в следующем месяце штраф за опоздание будет в два раза больше!</li>
											</ul>
										</div>
										
										<!-- Карточки статистики -->
										<div class="stats-grid" style="margin-bottom: 2rem;">
											<div class="stat-card">
    <div class="stat-icon late">
        <i class="fas fa-clock"></i>
    </div>
    <div class="stat-info">
        <div style="text-align: center; margin-bottom: 0.25rem;">
            <span style="font-size: 2rem; font-weight: 700;">${stats.late_count}</span>
        </div>
        <h3 style="text-align: center; margin-top: 0;">
    Опоздани${stats.late_count === 1 ? 'е' : (stats.late_count >= 2 && stats.late_count <= 4 ? 'я' : 'й')} в этом месяце
</h3>
        <div style="display: flex; align-items: baseline; justify-content: space-between; margin-bottom: 0.5rem;">
            <span class="stat-change ${stats.late_count <= 1 ? 'positive' : (stats.late_count <= 2 ? 'warning' : 'negative')}">
                ${stats.late_status}
            </span>
        </div>
        
        <!-- Прогресс-бар опозданий (лимит 2 опоздания) -->
        <div style="margin: 0.75rem 0;">
            <div style="display: flex; justify-content: space-between; font-size: 0.7rem; color: var(--text-secondary); margin-bottom: 0.25rem;">
                <span></span>
                <span>Лимит</span>
            </div>
            <div style="display: flex; gap: 2px; height: 8px; background: var(--bg); border-radius: 4px; overflow: hidden;">
                ${Array.from({length: 2}, (_, i) => `
                    <div style="flex: 1; background: ${i < stats.late_count 
                        ? (stats.late_count <= 1 ? 'var(--success)' : (stats.late_count <= 2 ? 'var(--warning)' : 'var(--error)')) 
                        : 'var(--border)'};"></div>
                `).join('')}
            </div>
        </div>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.5rem;">
            <span style="font-size: 0.8rem; color: var(--text-secondary);">
                <i class="fas fa-clock"></i> после 10:00
            </span>
            <span style="font-weight: 600; color: ${stats.total_fine > 0 ? 'var(--error)' : 'var(--text-secondary)'};">
                ${stats.total_fine > 0 ? `Штраф: ${stats.total_fine} ₽` : 'Без штрафа'}
            </span>
        </div>
    </div>
</div>
											
											<div class="stat-card">
    <div class="stat-icon bonus">
        <i class="fas fa-trophy"></i>
    </div>
    <div class="stat-info">
        <h3>Пунктуальность</h3>
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <div class="stat-value">${stats.bonus_percentage}%</div>
            <button class="btn" style="padding: 0.3rem 0.8rem; font-size: 0.85rem; font-weight: 600; border-radius: 20px;" onclick="showBonusDetails(${employee.id}, ${stats.current_month}, ${stats.current_year})">
				<i class="fas fa-info-circle" style="margin-right: 0.3rem;"></i> детали
			</button>
        </div>
        <div class="stat-change positive">
            ${stats.bonus_message}
        </div>
        <div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.5rem;">
            Открытие магазина до 9:45
        </div>
    </div>
</div>
											
											<div class="stat-card">
												<div class="stat-icon sales">
													<i class="fas fa-chart-line"></i>
												</div>
												<div class="stat-info">
													<h3>Выручка за месяц</h3>
													<div class="stat-value">${formatCurrency(stats.monthly_revenue)} <br /><span style="font-size:0.8rem; color:var(--text-secondary);">
													Лидер по выручке: ${stats.max_revenue ? formatCurrency(stats.max_revenue) : '...'}</span></div>
													<div class="stat-change positive">
														Вы на: ${stats.user_rank ? stats.user_rank + ' месте' : 'не определено'} из ${stats.total_employees ? stats.total_employees : '?'}
													</div>
												</div>
											</div>
											
											<div class="stat-card">
												<div class="stat-icon rating">
													<i class="fas fa-file-alt"></i>
												</div>
												<div class="stat-info">
													<h3>Отчёты за месяц</h3>
													<div class="stat-value">${stats.reports_count}</div>
													<!--div class="stat-change positive">
														${stats.work_days_percentage}% рабочих дней
													</div-->
												</div>
											</div>
										</div>
										
									</div>
								</div>
							</div>
						`;
						
						// Удаляем существующее модальное окно если есть
						const existingModal = document.getElementById('employeeStatsModal');
						if (existingModal) {
							existingModal.remove();
						}
						
						// Добавляем модальное окно в body
						document.body.insertAdjacentHTML('beforeend', modalHtml);
						
					} else {
						showNotification(data.error || 'Ошибка загрузки статистики', 'error');
					}
				})
				.catch(error => {
					showNotification('Ошибка при загрузке статистики', 'error');
				});
		}
		        // Функция редактирования записи об опоздании
        function editLateRecord(recordId) {
            fetch(`ajax.php?action=get_late_record&record_id=${recordId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.record) {
                        const record = data.record;
                        
                        // Заполняем форму редактирования
                        document.getElementById('editLateId').value = record.id;
                        document.getElementById('editLateStore').value = record.store;
                        document.getElementById('editLateWorkDate').value = record.work_date;
                        document.getElementById('editLateArrivalTime').value = record.arrival_time;
                        document.getElementById('editLateDepartureTime').value = record.departure_time || '';
                        document.getElementById('editLateReason').value = record.late_reason || '';
                        document.getElementById('editLateExcused').checked = record.is_excused == 1;
                        
                        // Загружаем список сотрудников в выпадающий список
                        const employeeSelect = document.getElementById('editLateEmployee');
                        employeeSelect.innerHTML = '<option value="">Выберите сотрудника</option>';
                        
                        fetch('ajax.php?action=get_late_records')
                            .then(response => response.json())
                            .then(lateData => {
                                if (lateData.employees) {
                                    lateData.employees.forEach(employee => {
                                        const option = document.createElement('option');
                                        option.value = employee.id;
                                        option.textContent = `${employee.last_name} ${employee.first_name}`;
                                        if (employee.id == record.employee_id) {
                                            option.selected = true;
                                        }
                                        employeeSelect.appendChild(option);
                                    });
                                }
                                
                                // Открываем модальное окно
                                openModal('editLateModal');
                            });
                        
                        // Обработчик формы редактирования
                        const form = document.getElementById('editLateForm');
                        form.onsubmit = function(e) {
                            e.preventDefault();
                            
                            const formData = new FormData(form);
                            const submitBtn = form.querySelector('button[type="submit"]');
                            const originalText = submitBtn.innerHTML;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
                            submitBtn.disabled = true;
                            
                            fetch('ajax.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    showNotification(data.message, 'success');
                                    closeModal('editLateModal');
                                    loadLateRecords(); // Обновляем таблицу
                                } else {
                                    showNotification(data.error, 'error');
                                }
                            })
                            .catch(error => {
                                showNotification('Ошибка при сохранении', 'error');
                            })
                            .finally(() => {
                                submitBtn.innerHTML = originalText;
                                submitBtn.disabled = false;
                            });
                        };
                    } else {
                        showNotification(data.error || 'Ошибка загрузки записи', 'error');
                    }
                })
                .catch(error => {
                    showNotification('Ошибка при загрузке записи', 'error');
                });
        }
		function closeModal(modalId) {
			const modal = document.getElementById(modalId);
			if (modal) {
				modal.style.display = 'none';
				setTimeout(() => modal.remove(), 300);
			}
		}
		
		function loadLateRules() {
			fetch('ajax.php?action=get_late_rules')
				.then(response => response.json())
				.then(data => {
					const tbody = document.getElementById('lateRulesBody');
					
					if (!data.rules || data.rules.length === 0) {
						tbody.innerHTML = `
							<tr>
								<td colspan="5" style="text-align: center; padding: 2rem; color: var(--text-secondary);">
									Нет правил опозданий
								</td>
							</tr>
						`;
						return;
					}
					
					let html = '';
					data.rules.forEach(rule => {
						html += `
							<tr>
								<td>${rule.store === 'all' ? 'Все магазины' : rule.store}</td>
								<td>
									<div style="display: flex; align-items: center; gap: 0.5rem;">
										<input type="time" id="late_rule_${rule.id}" 
											   value="${rule.late_rule_time}" 
											   style="padding: 0.25rem;"
											   onchange="updateLateRuleTime(${rule.id})">
									</div>
								</td>
								<td>
									<div style="display: flex; align-items: center; gap: 0.5rem;">
										<input type="time" id="bonus_rule_${rule.id}" 
											   value="${rule.bonus_rule_time}" 
											   style="padding: 0.25rem;"
											   onchange="updateBonusRuleTime(${rule.id})">
									</div>
								</td>
								<td>${rule.updated_at ? formatDateTime(rule.updated_at) : '-'}</td>
								<td>
									${rule.store !== 'all' ? `
										<button class="btn btn-danger" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" 
												onclick="deleteLateRule(${rule.id})">
											<i class="fas fa-trash"></i>
										</button>
									` : ''}
								</td>
							</tr>
						`;
					});
					
					tbody.innerHTML = html;
				});
		}
		
		function showBonusDetails(employeeId, month, year) {
			if (!employeeId) employeeId = <?php echo $user['id']; ?>;
			if (!month) month = new Date().getMonth() + 1;
			if (!year) year = new Date().getFullYear();

			// Селектор доступен только менеджерам (не продавцам)
			const isManager = <?php echo checkAccess($user, 'manager') ? 'true' : 'false'; ?>;

			const currentYear = new Date().getFullYear();
			const years = Array.from({length: 5}, (_, i) => currentYear - i);

			const monthOptions = Object.entries(monthNames)
				.map(([k, v]) => `<option value="${k}" ${k == month ? 'selected' : ''}>${v}</option>`)
				.join('');

			const yearOptions = years
				.map(y => `<option value="${y}" ${y == year ? 'selected' : ''}>${y}</option>`)
				.join('');

			const monthSelector = isManager ? `
				<div class="form-row" style="margin-bottom: 1.5rem; align-items: flex-end;">
					<div class="form-group" style="margin: 0;">
						<label class="form-label">Месяц</label>
						<select id="bonusDetailsMonth" class="form-input">
							${monthOptions}
						</select>
					</div>
					<div class="form-group" style="margin: 0;">
						<label class="form-label">Год</label>
						<select id="bonusDetailsYear" class="form-input">
							${yearOptions}
						</select>
					</div>
					<div class="form-group" style="margin: 0;">
						<button class="btn btn-primary" onclick="refreshBonusDetails(${employeeId})">
							<i class="fas fa-sync"></i> Обновить
						</button>
					</div>
				</div>
			` : '';

			const modalHtml = `
				<div class="modal" id="bonusDetailsModal" style="display: flex;">
					<div class="modal-content" style="max-width: 1200px;">
						<div class="modal-header">
							<h3>Детализация премии за <span id="bonusDetailsPeriod">${monthNames[month]} ${year}</span></h3>
							<button class="close-modal" onclick="closeModal('bonusDetailsModal')">&times;</button>
						</div>
						<div class="modal-body">
							${monthSelector}
							<div id="bonusDetailsContent">
								<div style="text-align: center; padding: 2rem;">
									<i class="fas fa-spinner fa-spin fa-2x"></i>
									<p>Загрузка данных...</p>
								</div>
							</div>
						</div>
					</div>
				</div>
			`;

			const existingModal = document.getElementById('bonusDetailsModal');
			if (existingModal) existingModal.remove();
			document.body.insertAdjacentHTML('beforeend', modalHtml);

			fetchBonusDetails(employeeId, month, year);
		}

		// Загрузка данных детализации премии
		function fetchBonusDetails(employeeId, month, year) {
			const container = document.getElementById('bonusDetailsContent');
			if (!container) return;

			container.innerHTML = `
				<div style="text-align: center; padding: 2rem;">
					<i class="fas fa-spinner fa-spin fa-2x"></i>
					<p>Загрузка данных...</p>
				</div>
			`;

			fetch(`ajax.php?action=get_bonus_details&employee_id=${employeeId}&month=${month}&year=${year}`, { credentials: 'include' })
				.then(response => response.json())
				.then(data => {
					if (!data.success) {
						container.innerHTML = `<div style="text-align: center; padding: 2rem; color: var(--error);">
							<i class="fas fa-exclamation-triangle"></i> ${data.error || 'Ошибка загрузки'}
						</div>`;
						return;
					}

					// Обновляем заголовок периода
					const periodEl = document.getElementById('bonusDetailsPeriod');
					if (periodEl) {
						periodEl.textContent = `${monthNames[month]} ${year}`;
					}

					renderBonusDetailsContent(data, container);
				})
				.catch(error => {
					console.error('Ошибка загрузки деталей:', error);
					container.innerHTML = `<div style="text-align: center; padding: 2rem; color: var(--error);">
						<i class="fas fa-exclamation-triangle"></i> Ошибка: ${error.message}
					</div>`;
				});
		}

		// Обновить детализацию после смены месяца/года
		function refreshBonusDetails(employeeId) {
			const monthEl = document.getElementById('bonusDetailsMonth');
			const yearEl = document.getElementById('bonusDetailsYear');
			if (!monthEl || !yearEl) return;

			const month = parseInt(monthEl.value);
			const year = parseInt(yearEl.value);
			fetchBonusDetails(employeeId, month, year);
		}

		// Отрисовка содержимого модального окна
		function renderBonusDetailsContent(data, container) {
			let rowsHtml = '';

			if (data.details && data.details.length > 0) {
				data.details.forEach(day => {
					const changeClass = day.change > 0 ? 'positive' : (day.change < 0 ? 'negative' : 'neutral');
					const changeSign = day.change > 0 ? '+' + day.change : day.change;
					rowsHtml += `
						<tr>
							<td>${formatDate(day.date)}</td>
							<td>${day.arrival_time}</td>
							<td>${day.category}</td>
							<td class="${changeClass}">${day.change !== 0 ? changeSign + '%' : '-'}</td>
							<td>${day.running_percent}%</td>
							<td>${day.fine ? day.fine + ' ₽' : '-'}</td>
							<td>${day.is_excused ? 'Да' : 'Нет'}</td>
							<td>${day.late_reason || '-'}</td>
						</tr>
					`;
				});
			} else {
				rowsHtml = '<tr><td colspan="8" style="text-align:center; padding: 2rem; color: var(--text-secondary);">Нет данных за этот месяц</td></tr>';
			}

			const multiplierNotice = data.multiplier > 1 ? `
				<div style="margin-top: 0.5rem; padding: 0.5rem; background: #fee2e2; border-radius: 8px; color: #991b1b;">
					<i class="fas fa-exclamation-triangle"></i> 
					<strong>Внимание!</strong> В прошлом месяце (${data.prev_month_late_count} опозданий) был превышен лимит.<br>
					<strong>Штрафы в этом месяце увеличены в ${data.multiplier} раза!</strong>
				</div>
			` : '';

			container.innerHTML = `
				<div style="margin-bottom: 1rem;">
					<strong>Сотрудник:</strong> ${data.employee_name}<br>
					<strong>Итоговый процент премии:</strong> <span style="color: var(--primary); font-size: 1.2rem;">${data.final_percent}%</span>
					${multiplierNotice}
				</div>
				<div class="table-container">
					<table>
						<thead>
							<tr>
								<th>Дата</th>
								<th>Приход</th>
								<th>Категория</th>
								<th>Изменение</th>
								<th>Текущий %</th>
								<th>Штраф</th>
								<th>Уваж.</th>
								<th>Причина</th>
							</tr>
						</thead>
						<tbody>
							${rowsHtml}
						</tbody>
					</table>
				</div>
			`;
		}

		function addLateRule() {
			const mainContent = document.getElementById('main-content');
			
			const modalHtml = `
				<div class="modal" id="addLateRuleModal" style="display: flex;">
					<div class="modal-content">
						<div class="modal-header">
							<h3>Добавить правило опозданий</h3>
							<button class="close-modal" onclick="closeModal('addLateRuleModal')">&times;</button>
						</div>
						<div class="modal-body">
							<form id="addLateRuleForm">
								<div class="form-group">
									<label class="form-label">Магазин</label>
									<select name="store" class="form-input" required>
										<option value="">Выберите магазин</option>
										<option value="Астраханская">Астраханская</option>
										<option value="Богдановка">Богдановка</option>
										<option value="Грэс">Грэс</option>
										<option value="Гурзуфская">Гурзуфская</option>
										<option value="Заречное">Заречное</option>
										<option value="Киевская">Киевская</option>
										<option value="Никанорова">Никанорова</option>
									</select>
								</div>
								
								<div class="form-row">
									<div class="form-group">
										<label class="form-label">Опоздание после (время)</label>
										<input type="time" name="late_rule_time" class="form-input" required value="09:00">
										<div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.25rem;">
											Приход позже этого времени считается опозданием
										</div>
									</div>
									<div class="form-group">
										<label class="form-label">Для премии до (время)</label>
										<input type="time" name="bonus_rule_time" class="form-input" required value="09:00">
										<div style="font-size: 0.75rem; color: var(--text-secondary); margin-top: 0.25rem;">
											Для получения премии нужно приходить до этого времени
										</div>
									</div>
								</div>
								
								<div class="form-actions">
									<button type="submit" class="btn btn-success">
										<i class="fas fa-save"></i> Сохранить правило
									</button>
									<button type="button" class="btn btn-secondary" onclick="closeModal('addLateRuleModal')">
										Отмена
									</button>
								</div>
							</form>
						</div>
					</div>
				</div>
			`;
			
			// Удаляем существующий модальный окно если есть
			const existingModal = document.getElementById('addLateRuleModal');
			if (existingModal) {
				existingModal.remove();
			}
			
			document.body.insertAdjacentHTML('beforeend', modalHtml);
			
			const form = document.getElementById('addLateRuleForm');
			form.addEventListener('submit', function(e) {
				e.preventDefault();
				
				const formData = new FormData(form);
				formData.append('action', 'save_late_rule');
				
				const submitBtn = form.querySelector('button[type="submit"]');
				const originalText = submitBtn.innerHTML;
				submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
				submitBtn.disabled = true;
				
				fetch('ajax.php', {
					method: 'POST',
					body: formData
				})
				.then(response => response.json())
				.then(data => {
					if (data.success) {
						showNotification(data.message, 'success');
						closeModal('addLateRuleModal');
						loadLateRules();
					} else {
						showNotification(data.error, 'error');
					}
				})
				.catch(error => {
					showNotification('Ошибка при сохранении', 'error');
				})
				.finally(() => {
					submitBtn.innerHTML = originalText;
					submitBtn.disabled = false;
				});
			});
		}

		function updateLateRuleTime(ruleId) {
			const timeInput = document.getElementById(`late_rule_${ruleId}`);
			const timeValue = timeInput.value;
			
			if (!timeValue) return;
			
			const formData = new FormData();
			formData.append('action', 'save_late_rule');
			formData.append('rule_id', ruleId);
			formData.append('late_rule_time', timeValue);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification('Время опоздания обновлено', 'success');
				} else {
					showNotification(data.error, 'error');
					// Восстанавливаем предыдущее значение
					loadLateRules();
				}
			});
		}

		function updateBonusRuleTime(ruleId) {
			const timeInput = document.getElementById(`bonus_rule_${ruleId}`);
			const timeValue = timeInput.value;
			
			if (!timeValue) return;
			
			const formData = new FormData();
			formData.append('action', 'save_late_rule');
			formData.append('rule_id', ruleId);
			formData.append('bonus_rule_time', timeValue);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification('Время для премии обновлено', 'success');
				} else {
					showNotification(data.error, 'error');
					// Восстанавливаем предыдущее значение
					loadLateRules();
				}
			});
		}

		function deleteLateRule(ruleId) {
			if (!confirm('Удалить это правило?')) {
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'delete_late_rule');
			formData.append('rule_id', ruleId);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					loadLateRules();
				} else {
					showNotification(data.error, 'error');
				}
			});
		}

		function formatDateTime(datetimeString) {
			if (!datetimeString) return '-';
			const date = new Date(datetimeString);
			return date.toLocaleDateString('ru-RU') + ' ' + date.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' });
		}

		function filterLateRecords() {
			loadLateRecords();
		}

		function refreshLateRecords() {
			loadLateRecords();
			showNotification('Данные об опозданиях обновлены', 'success');
		}

		function deleteLateRecord(recordId) {
			if (!confirm('Удалить эту запись об опоздании?')) {
				return;
			}
			
			const formData = new FormData();
			formData.append('action', 'delete_late_record');
			formData.append('record_id', recordId);
			
			fetch('ajax.php', {
				method: 'POST',
				body: formData
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					showNotification(data.message, 'success');
					loadLateRecords();
				} else {
					showNotification(data.error, 'error');
				}
			});
		}
		
        // Вспомогательные функции
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.innerHTML = `
                <div class="notification-icon">
                    <i class="fas fa-${type === 'success' ? 'check' : 'exclamation'}"></i>
                </div>
                <div>${message}</div>
            `;
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.remove();
            }, 3000);
        }
        
        function calculateTotals() {
            const form = document.getElementById('reportForm');
            const cashStart = parseInt(form.cash_start.value) || 0;
            const purchase = parseInt(form.purchase.value) || 0;
            const expense = parseInt(form.expense.value) || 0;
            const income = parseInt(form.income.value) || 0;
            const encashment = parseInt(form.encashment.value) || 0;
            const cashless = parseInt(form.cashless.value) || 0;
            
            // Рассчитываем выручку: приход - расход + безналичные
            const revenue = income - expense + cashless;
            // Рассчитываем кассу на конец: начало + приход - расход - инкассация
            const cashEnd = cashStart + income - expense - encashment;
            
            if (form.revenue) form.revenue.value = revenue;
            if (form.cash_end) form.cash_end.value = cashEnd;
            
            showNotification('Итоги рассчитаны автоматически', 'success');
        }
        
        function toggleEmployee(employeeId, isActive) {
            const newStatus = isActive ? 0 : 1; // Инвертируем статус
            const actionText = isActive ? 'Заблокировать' : 'Разблокировать';
            
            if (!confirm(`${actionText} сотрудника?`)) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'toggle_employee');
            formData.append('employee_id', employeeId);
            formData.append('new_status', newStatus); // Отправляем новый статус
            
            fetch('ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification(data.message, 'success');
                    // Перезагружаем список сотрудников
                    setTimeout(() => {
                        loadEmployees();
                    }, 300);
                } else {
                    showNotification(data.error, 'error');
                }
            });
        }
        
        function editReport(reportId) {
            fetch(`ajax.php?action=get_report&id=${reportId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        document.getElementById('editReportId').value = reportId;
                        document.getElementById('editEmployeeId').value = data.report.employee_id;
                        document.getElementById('editStore').value = data.report.store;
                        document.getElementById('editReportDate').value = data.report.report_date;
                        openModal('editReportModal');
                    }
                });
        }
        
        function deleteReport(reportId) {
            if (!confirm('Удалить этот отчёт?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_report');
            formData.append('report_id', reportId);
            
            fetch('ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification(data.message, 'success');
                    loadAllReports();
                } else {
                    showNotification(data.error, 'error');
                }
            });
        }
        
        function filterReports() {
            const month = document.getElementById('filterMonth').value;
            const year = document.getElementById('filterYear').value;
            const store = document.getElementById('filterStore').value;
            
            let url = `ajax.php?action=get_all_reports&month=${month}&year=${year}`;
            if (store) {
                url += `&store=${encodeURIComponent(store)}`;
            }
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    // Обновляем таблицу отчётов
                    let reportsHtml = '';
                    data.reports.forEach(report => {
                        reportsHtml += `
                            <tr>
                                <td style="white-space: nowrap;">${formatDate(report.report_date)}</td>
                                <td>${report.employee_name}</td>
                                <td>${report.store}</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.cash_start)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.cash_end)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.revenue)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.income)} ₽</td>
                                <td>${new Intl.NumberFormat('ru-RU').format(report.expense)} ₽</td>
                                <td>
                                    <button class="btn btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="editReport(${report.id})">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn btn-danger" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;" onclick="deleteReport(${report.id})">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    
                    const tableBody = document.querySelector('.table-container tbody');
                    if (tableBody) {
                        tableBody.innerHTML = reportsHtml;
                    }
                    
                    // Обновляем статистику
                    const summaryDiv = document.querySelector('.card:nth-child(3) .grid');
                    if (summaryDiv) {
                        summaryDiv.innerHTML = `
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--primary);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_revenue)} ₽</div>
                                <div style="color: var(--text-secondary);">Общая выручка</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--success);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_encashment)} ₽</div>
                                <div style="color: var(--text-secondary);">Инкассация</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--error);">${new Intl.NumberFormat('ru-RU').format(data.summary.total_cashless)} ₽</div>
                                <div style="color: var(--text-secondary);">Безнал</div>
                            </div>
                            <div style="text-align: center; padding: 1rem; background: var(--bg); border-radius: 8px;">
                                <div style="font-size: 2rem; font-weight: 700; color: var(--accent);">${data.summary.report_count}</div>
                                <div style="color: var(--text-secondary);">Количество отчётов</div>
                            </div>
                        `;
                    }
                });
        }
        
        function exportReports() {
            const month = document.getElementById('filterMonth').value;
            const year = document.getElementById('filterYear').value;
            const store = document.getElementById('filterStore').value;
            
            let url = `ajax.php?action=export_reports&month=${month}&year=${year}&format=excel`;
            if (store) {
                url += `&store=${encodeURIComponent(store)}`;
            }
            
            window.open(url, '_blank');
        }
        
        function editFullReport(reportId) {
    fetch(`ajax.php?action=get_report&id=${reportId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.report) {
                const report = data.report;
                document.getElementById('editFullReportId').value = reportId;
                document.getElementById('editFullEmployeeId').value = report.employee_id;
                
                // Используем store_name, который теперь должен приходить из сервера
				if (report.store_name) {
					document.getElementById('editFullStore').value = report.store_name;
				} else {
					// Если по какой-то причине store_name не пришел, оставляем как есть
					document.getElementById('editFullStore').value = report.store;
				}
                
                document.getElementById('editFullReportDate').value = report.report_date;
                document.getElementById('editFullCashStart').value = report.cash_start;
                document.getElementById('editFullCashEnd').value = report.cash_end;
				document.getElementById('editFullCo2Full').value = report.co2_full || 0;
				document.getElementById('editFullCo2Empty').value = report.co2_empty || 0;
				document.getElementById('editFullNitrogenFull').value = report.nitrogen_full || 0;
				document.getElementById('editFullNitrogenEmpty').value = report.nitrogen_empty || 0;
                document.getElementById('editFullPurchase').value = report.purchase;
                document.getElementById('editFullPurchaseComment').value = report.purchase_comment || '';
                document.getElementById('editFullExpense').value = report.expense;
                document.getElementById('editFullExpenseComment').value = report.expense_comment || '';
                document.getElementById('editFullIncome').value = report.income;
                document.getElementById('editFullEncashment').value = report.encashment;
                document.getElementById('editFullRevenue').value = report.revenue;
                document.getElementById('editFullCashless').value = report.cashless;
                
                openModal('editFullReportModal');
                        
                        // Обработчик формы
                        const form = document.getElementById('editFullReportForm');
                        form.onsubmit = function(e) {
                            e.preventDefault();
                            
                            const formData = new FormData(form);
                            const submitBtn = form.querySelector('button[type="submit"]');
                            const originalText = submitBtn.innerHTML;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Сохранение...';
                            submitBtn.disabled = true;
                            
                            fetch('ajax.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => response.json())
                            .then(data => {
                                if (data.success) {
                                    showNotification(data.message, 'success');
                                    closeModal('editFullReportModal');
                                    loadDashboard();
                                } else {
                                    showNotification(data.error, 'error');
                                }
                            })
                            .catch(error => {
                                showNotification('Ошибка при сохранении', 'error');
                            })
                            .finally(() => {
                                submitBtn.innerHTML = originalText;
                                submitBtn.disabled = false;
                            });
                        };
                    }
                });
        }
        
        // Загружаем дашборд по умолчанию
        <?php if ($user): ?>
            document.addEventListener('DOMContentLoaded', function() {
                loadDashboard(); // Если надо форма ежедневного отчёта по умолчанию - loadDailyReport();
            });
        <?php endif; ?>
		
		// Закрытие модальных окон по ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modals = document.querySelectorAll('.modal');
                modals.forEach(modal => {
                    if (modal.style.display === 'flex') {
                        closeModal(modal.id);
                    }
                });
            }
        });
		
		// Закрытие по клику вне модального окна
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal')) {
                closeModal(e.target.id);
            }
        });
		
		function filterDashboardReports() {
    const month = document.getElementById('filterDashboardMonth').value;
    const year = document.getElementById('filterDashboardYear').value;
    
    // Показываем сообщение о загрузке
    const mainContent = document.getElementById('main-content');
    mainContent.innerHTML = `
        <div style="text-align: center; padding: 2rem;">
            <i class="fas fa-spinner fa-spin fa-2x"></i>
            <p>Загрузка данных за выбранный период...</p>
        </div>
    `;
    
    // Загружаем дашборд с новыми параметрами
    loadDashboard(month, year);
}
// Функция форматирования даты (если её ещё нет)
function formatDate(dateString) {
    if (!dateString) return '';
    const date = new Date(dateString);
    const day = date.getDate().toString().padStart(2, '0');
    const month = (date.getMonth() + 1).toString().padStart(2, '0');
    const year = date.getFullYear().toString().slice(-2);
    return `${day}.${month}.${year}`;
}

    </script>
</body>
</html>