// (Reemplaza el contenido de tu archivo update_customer_details.php con este)
<?php
require 'db_config.php';

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;
$details = $input['details'] ?? [];

if (empty($sender_id) || empty($details)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Faltan sender_id o detalles.']);
    exit;
}

// Columnas permitidas para evitar inyecciones de SQL en los nombres de columna
$allowed_columns = ['customer_name', 'customer_phone', 'customer_email', 'customer_address'];
$updates = [];
$params = [];
$types = '';

foreach ($details as $key => $value) {
    if (in_array($key, $allowed_columns)) {
        $updates[] = "$key = ?";
        $params[] = $value; // Usamos el valor directamente
        $types .= 's';
    }
}

if (empty($updates)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'No hay campos válidos para actualizar.']);
    exit;
}

// Añadimos sender_id y company_id a los parámetros para el WHERE
$params[] = $sender_id;
$params[] = $company_id;
$types .= 'si';

// Construimos y ejecutamos la consulta
$sql = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE sender_id = ? AND company_id = ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param($types, ...$params);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => 'Detalles actualizados correctamente.']);
    } else {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Error al actualizar los detalles.']);
    }
    $stmt->close();
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error al preparar la consulta.']);
}

$conn->close();
?>