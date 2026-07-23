<?php
require __DIR__ . '/escpos-php/autoload.php';

use Mike42\Escpos\EscposImage;
use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;

$imagePath = __DIR__ . '/CodeIgniter-3.1.13/images/tux.png';
if (!is_file($imagePath)) {
    fwrite(STDERR, "Image not found: {$imagePath}" . PHP_EOL);
    exit(1);
}

$connector = new DummyPrintConnector();
$printer = new Printer($connector);
$data = '';

try {
    $image = EscposImage::load($imagePath, false);
    $printer->bitImageColumnFormat($image);
    $printer->text("ok\n");
    $data = $connector->getData();
} finally {
    $printer->close();
}

echo 'bytes=' . strlen($data) . PHP_EOL;
