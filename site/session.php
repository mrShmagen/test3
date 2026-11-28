<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
$user=current_user($db);
if(!$user)http_response_code(401);
echo json_encode(['authenticated'=>(bool)$user]);
