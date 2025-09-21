<?php
require 'db_config.php';
date_default_timezone_set('America/Guatemala');

// --- Función para detectar y extraer datos del cliente ---
function extract_customer_data($text, $conn, $conversation_id) {
    $patterns = [
        'customer_name'   => '/(?:mi nombre es|nombre:|me llamo)\s*([A-Za-záéíóúÁÉÍÓÚñÑ\s]+)/i',
        'customer_email'  => '/(?:mi correo es|correo:|email:)\s*([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/i',
        'customer_phone'  => '/(?:mi teléfono es|teléfono:|celular:|whatsapp:)\s*(\+?\d{8,15})/i',
        'customer_address'=> '/(?:mi dirección es|dirección:|envío a:)\s*([^,.\n]+)/i'
    ];
    $updates = [];
    $params = [];
    $types = '';

    foreach ($patterns as $field => $pattern) {
        if (preg_match($pattern, $text, $matches)) {
            $updates[] = "$field = ?";
            $params[] = trim($matches[1]);
            $types .= 's';
        }
    }

    if (!empty($updates)) {
        $params[] = $conversation_id;
        $types .= 'i';
        $sql = "UPDATE conversations SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
        }
    }
}

$token = $_GET['token'] ?? null;
if (!$token) {
    http_response_code(400);
    exit('Token no proporcionado.');
}

$stmt_company = $conn->prepare("SELECT id FROM companies WHERE webhook_token = ?");
$stmt_company->bind_param("s", $token);
$stmt_company->execute();
$result_company = $stmt_company->get_result();
if ($result_company->num_rows === 0) {
    http_response_code(403);
    exit('Token inválido.');
}
$company_id = $result_company->fetch_assoc()['id'];
$stmt_company->close();

$json = file_get_contents('php://input');
$data = json_decode($json, true);

if ($data && isset($data['sender_id'])) {
    $sender_id = $data['sender_id'];
    $sender_name = $data['sender_name'] ?? 'Usuario Instagram';
    
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $result = $stmt_conv->get_result();
    
    if ($result->num_rows > 0) {
        $conversation_id = $result->fetch_assoc()['id'];
        $stmt_update = $conn->prepare("UPDATE conversations SET last_updated = NOW(), last_message_from_user = TRUE WHERE id = ?");
        $stmt_update->bind_param("i", $conversation_id);
        $stmt_update->execute();
        $stmt_update->close();
    } else {
        $stmt_insert = $conn->prepare("INSERT INTO conversations (company_id, sender_id, sender_name) VALUES (?, ?, ?)");
        $stmt_insert->bind_param("iss", $company_id, $sender_id, $sender_name);
        $stmt_insert->execute();
        $conversation_id = $stmt_insert->insert_id;
        $stmt_insert->close();
    }
    $stmt_conv->close();

    // --- INICIO DE LA CORRECCIÓN FINAL ---
$message_text = $data['message_text'] ?? null;
$timestamp = date('Y-m-d H:i:s');

// Variables por defecto
$message_type = 'text';
$media_url = null;
$db_message_text = $message_text;

// Detectar si el texto del mensaje es una URL de imagen de Facebook/Instagram
// (basado en la URL de tu captura de pantalla)
if (preg_match('/https:\/\/lookaside\.fbsbx\.com\//', $message_text)) {
    $message_type = 'image';
    $media_url = $message_text; // La URL de la imagen es el propio mensaje
    $db_message_text = '[Imagen]';   // Texto para guardar en la base de datos
}

// Guardamos el mensaje solo si hay algo que guardar
if ($db_message_text) {
    $stmt_msg = $conn->prepare(
        "INSERT INTO messages (conversation_id, message_text, is_from_user, timestamp, message_type, media_url) VALUES (?, ?, 1, ?, ?, ?)"
    );

    // CORRECCIÓN DEL ERROR: El bind_param debe tener 5 tipos ("issss"), no 6.
    $stmt_msg->bind_param("issss", $conversation_id, $db_message_text, $timestamp, $message_type, $media_url);
    $stmt_msg->execute();
    $stmt_msg->close();

    // Solo intentamos extraer datos si el mensaje era de tipo texto
    if ($message_type === 'text' && $message_text) {
        extract_customer_data($message_text, $conn, $conversation_id);
    }
}
// --- FIN DE LA CORRECCIÓN FINAL ---
    
    echo json_encode(['status' => 'success', 'message' => 'Webhook procesado.']);

} else {
     http_response_code(400);
     echo json_encode(['status' => 'error', 'message' => 'Cuerpo de la solicitud inválido.']);
}

$conn->close();
?>