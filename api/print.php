<?php

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Only POST method is allowed.'
    ]);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody, true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON payload.'
    ]);
    exit;
}

$libraryPath = __DIR__ . '/../escpos-php/src';

if (!is_dir($libraryPath)) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'escpos-php source not found. Put the GitHub repo in project folder as escpos-php.'
    ]);
    exit;
}

spl_autoload_register(function ($class) use ($libraryPath) {
    $prefix = 'Mike42\\Escpos\\';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $filePath = $libraryPath . '/Mike42/Escpos/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($filePath)) {
        require_once $filePath;
    }
});

$connectorType = isset($payload['connector_type']) ? strtolower(trim((string) $payload['connector_type'])) : '';
$printerTarget = isset($payload['printer_target']) ? trim((string) $payload['printer_target']) : '';
$copies = isset($payload['copies']) ? (int) $payload['copies'] : 1;
$feedLines = isset($payload['feed_lines']) ? (int) $payload['feed_lines'] : 3;
$shouldCut = isset($payload['cut']) ? (bool) $payload['cut'] : true;

$text = '';
if (isset($payload['text']) && is_string($payload['text'])) {
    $text = $payload['text'];
} elseif (isset($payload['lines']) && is_array($payload['lines'])) {
    $cleanLines = [];
    foreach ($payload['lines'] as $line) {
        $cleanLines[] = (string) $line;
    }
    $text = implode("\n", $cleanLines);
}

if ($connectorType === '' || $printerTarget === '' || $text === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'connector_type, printer_target, and text (or lines) are required.'
    ]);
    exit;
}

if ($copies < 1) {
    $copies = 1;
}

if ($feedLines < 0) {
    $feedLines = 0;
}

try {
    switch ($connectorType) {
        case 'windows':
        case 'file':
            $connector = new \Mike42\Escpos\PrintConnectors\WindowsPrintConnector($printerTarget);
            break;

        case 'network':
            $host = $printerTarget;
            $port = isset($payload['port']) ? (int) $payload['port'] : 9100;
            $connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($host, $port);
            break;

        case 'dummy':
            $connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
            break;

        default:
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Unsupported connector_type. Use windows, file, network, or dummy.'
            ]);
            exit;
    }

    $printer = new \Mike42\Escpos\Printer($connector);

    for ($i = 0; $i < $copies; $i++) {
        $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
        $printer->text(rtrim($text) . "\n");
        $printer->feed($feedLines);

        if ($shouldCut) {
            $printer->cut();
        }
    }

    $printer->close();

    echo json_encode([
        'success' => true,
        'message' => 'Print job sent successfully.',
        'connector_type' => $connectorType,
        'printer_target' => $printerTarget,
        'copies' => $copies
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Print failed: ' . $e->getMessage()
    ]);
}
