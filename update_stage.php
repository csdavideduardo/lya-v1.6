<?php
require 'db_config.php';

$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['sender_id'], $input['new_stage'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'sender_id y new_stage son requeridos.']);
    exit;
}

$sender_id = $input['sender_id'];
$new_stage = $input['new_stage'];

$stmt = $conn->prepare("UPDATE conversations SET sales_stage = ? WHERE sender_id = ?");
$stmt->bind_param("ss", $new_stage, $sender_id);

if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Etapa actualizada correctamente.']);
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Error al actualizar la etapa.']);
}

$stmt->close();
$conn->close();
?>