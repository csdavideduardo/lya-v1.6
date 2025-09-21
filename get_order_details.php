<?php
require 'db_config.php';

$order_id = $_GET['order_id'] ?? null;

if (!$order_id) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Falta el ID de la orden.']);
    exit;
}

// 1. Obtener los detalles de la conversación asociada a la orden
$sql_details = "SELECT
                    c.sender_id,
                    c.sender_name,
                    c.sales_stage
                FROM
                    orders o
                JOIN
                    conversations c ON o.conversation_id = c.id
                WHERE
                    o.id = ?
                LIMIT 1";

$stmt_details = $conn->prepare($sql_details);
$stmt_details->bind_param("i", $order_id);
$stmt_details->execute();
$result_details = $stmt_details->get_result();
$order_details = $result_details->fetch_assoc();
$stmt_details->close();

// 2. Obtenemos los productos (items) de la orden específica
$sql_items = "SELECT
            product_name,
            quantity,
            price_at_sale
        FROM
            order_items
        WHERE
            order_id = ?";

$stmt_items = $conn->prepare($sql_items);
$stmt_items->bind_param("i", $order_id);
$stmt_items->execute();
$result_items = $stmt_items->get_result();
$order_items = [];

if ($result_items) {
    while($row = $result_items->fetch_assoc()) {
        $order_items[] = $row;
    }
}
$stmt_items->close();

// 3. Devolvemos una estructura JSON combinada
echo json_encode([
    'details' => $order_details,
    'items' => $order_items
]);

$conn->close();
?>