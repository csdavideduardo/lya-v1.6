<?php
require 'db_config.php';

// --- INICIO DE LA CORRECCIÓN ---

// 1. AÑADIMOS EL BLOQUE DE SEGURIDAD
// Primero, verificamos que un usuario haya iniciado sesión y obtenemos el ID de su empresa.
if (!isset($_SESSION['company_id'])) {
    http_response_code(401); // Error: No Autorizado
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

// --- FIN DE LA CORRECCIÓN ---

$sender_id = $_GET['sender_id'] ?? null;
if (!$sender_id) {
  http_response_code(400); // Error: Solicitud incorrecta
  echo json_encode(["status"=>"error","message"=>"Sender ID es requerido."]);
  exit;
}

// Buscamos la conversación, pero ahora nos aseguramos de que pertenezca a la empresa del usuario que inició sesión.
$stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
$stmt_conv->bind_param("si", $sender_id, $company_id);
$stmt_conv->execute();
$result_conv = $stmt_conv->get_result();
$conversation = $result_conv->fetch_assoc();
$stmt_conv->close();

$messages = [];

// Solo si encontramos una conversación que cumpla con los requisitos, buscamos sus mensajes.
if ($conversation) {
    $conversation_id = $conversation['id'];

    // Esta consulta ya es correcta y eficiente.
    $sql = "SELECT message_text, is_from_user, message_type, media_url
            FROM messages
            WHERE conversation_id = ?
            ORDER BY timestamp ASC";

    $stmt_msg = $conn->prepare($sql);
    $stmt_msg->bind_param("i", $conversation_id);
    $stmt_msg->execute();
    $res = $stmt_msg->get_result();

    while ($row = $res->fetch_assoc()) {
        $messages[] = $row;
    }
    $stmt_msg->close();
}

$conn->close();
echo json_encode($messages);
?>