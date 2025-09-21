<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

$input = json_decode(file_get_contents('php://input'), true);
$sender_id = $input['sender_id'] ?? null;

if (!$sender_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID del remitente.']);
    exit;
}

$conn->begin_transaction();

try {
    // 1. Obtener datos de la conversación (asegurándonos que es de nuestra empresa)
    $stmt_conv = $conn->prepare("SELECT id, customer_name, customer_phone, customer_email, customer_address, payment_method FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $conversation = $stmt_conv->get_result()->fetch_assoc();
    $stmt_conv->close();
    if (!$conversation) throw new Exception('Conversación no encontrada o no pertenece a tu empresa.');
    
    // ... (El resto del script hasta la lógica del cliente es igual)

    // 3. Lógica de Cliente: Buscar o Crear (ahora con company_id)
    $client_id = null;
    if (!empty($customer_email)) {
        $stmt_client = $conn->prepare("SELECT id FROM clients WHERE email = ? AND company_id = ?");
        $stmt_client->bind_param("si", $customer_email, $company_id);
        $stmt_client->execute();
        $client_result = $stmt_client->get_result();
        
        if ($client_result->num_rows > 0) {
            $client_id = $client_result->fetch_assoc()['id'];
        } else {
            // Cliente no encontrado, lo creamos con el company_id
            $sql_new_client = "INSERT INTO clients (company_id, name, email, phone, address) VALUES (?, ?, ?, ?, ?)";
            $stmt_new_client = $conn->prepare($sql_new_client);
            $stmt_new_client->bind_param("issss", $company_id, $customer_name, $customer_email, $conversation['customer_phone'], $conversation['customer_address']);
            $stmt_new_client->execute();
            $client_id = $stmt_new_client->insert_id;
            $stmt_new_client->close();
        }
        $stmt_client->close();
    }
    
    // ... (El resto del script hasta crear la orden es igual)

    // 5. Crear la orden en la tabla `orders`, AHORA CON company_id
    $sql_order = "INSERT INTO orders (company_id, conversation_id, client_id, order_number, total_amount, customer_name, customer_phone, customer_email, customer_address, payment_method) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt_order = $conn->prepare($sql_order);
    $stmt_order->bind_param("iiisdsssss", $company_id, $conversation_id, $client_id, $order_number, $total_amount, $customer_name, $conversation['customer_phone'], $customer_email, $conversation['customer_address'], $conversation['payment_method']);
    if (!$stmt_order->execute()) throw new Exception('Error al guardar la orden.');
    $order_id = $stmt_order->insert_id;
    $stmt_order->close();

    // ... (El resto de la lógica para mover items y vaciar carrito es igual)

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => 'Orden creada exitosamente.', 'order_number' => $order_number]);

} catch (Exception $e) {
    $conn->rollback();
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>