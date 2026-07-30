<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Print_api extends CI_Controller {

	private $network_default = '192.168.10.229';
	// private $network_default = '169.254.108.220';	

	public function __construct()
	{
		parent::__construct();
		date_default_timezone_set('Asia/Jakarta');
	}

	public function index()
	{
		echo 'welcome_message';
	}

	public function tester()
	{
		$this->load->helper('url');
		$this->load->view('print_tester');
	}

	private function applyCorsHeaders()
	{
		$origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
		$allowedOrigins = array(
			'https://sistem.faithfultdj.com'
		);

		if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
			$this->output->set_header('Access-Control-Allow-Origin: ' . $origin);
			$this->output->set_header('Vary: Origin');
			$this->output->set_header('Access-Control-Allow-Credentials: true');
		} else {
			$this->output->set_header('Access-Control-Allow-Origin: *');
		}

		$this->output->set_header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
		$this->output->set_header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin');
		$this->output->set_header('Access-Control-Max-Age: 86400');

	}

	private function isOptionsRequest()
	{
		if (strtoupper($this->input->method(TRUE)) !== 'OPTIONS') {
			return false;
		}

		$this->output
			->set_status_header(204)
			->set_output('');

		return true;
	}

	private function bootstrapEscpos()
	{
		$libraryPath = realpath(APPPATH . '../../escpos-php/src');
		if ($libraryPath === false || !is_dir($libraryPath)) {
			$this->respond(500, array(
				'success' => false,
				'message' => 'escpos-php source not found. Put the GitHub repo in project folder as escpos-php.'
			));
			return false;
		}

		static $escposAutoloadRegistered = false;
		if (!$escposAutoloadRegistered) {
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

			$escposAutoloadRegistered = true;
		}

		return true;
	}

	private function print_column_8dot_with_pacing(\Mike42\Escpos\Printer $printer, \Mike42\Escpos\EscposImage $img, $size)
	{
		// TM-U220 paths can garble image data if commands are sent too quickly.
		$printer->bitImageColumnFormat($img, $size); 
		usleep(200000);
	}

	private function get_locked_column_mode_size()
	{
		// escpos-php maps these flags to ESC * m=0 for bitImageColumnFormat().
		// Keep this locked because other image command families were unreliable here.
		return \Mike42\Escpos\Printer::IMG_DOUBLE_HEIGHT | \Mike42\Escpos\Printer::IMG_DOUBLE_WIDTH;
	}

	private function printQrCodeWithFallback($printer, $content, $nativeSize = 6, $imageSizePx = 220)
	{
		$qrContent = trim((string) $content);
		if ($qrContent === '') {
			return;
		}

		try {
			$printer->qrCode($qrContent, \Mike42\Escpos\Printer::QR_ECLEVEL_L, (int) $nativeSize, \Mike42\Escpos\Printer::QR_MODEL_2);
			return;
		} catch (Exception $nativeQrEx) {
			// Some firmware prints raw QR bytes as text; fallback to image QR.
		}

		$qrImagePath = null;
		try {
			$qrImagePath = $this->downloadQrImageTempFile($qrContent, (int) $imageSizePx);
			$qrImage = \Mike42\Escpos\EscposImage::load($qrImagePath, false, array('gd', 'imagick', 'native'));
			$this->print_column_8dot_with_pacing($printer, $qrImage, $this->get_locked_column_mode_size());
		} catch (Exception $imageQrEx) {
			$printer->text($qrContent . "\n");
		} finally {
			if ($qrImagePath !== null && is_file($qrImagePath)) {
				@unlink($qrImagePath);
			}
		}
	}

	private function downloadQrImageTempFile($content, $sizePx = 220)
	{
		$size = (int) $sizePx;
		if ($size < 80) {
			$size = 80;
		}
		if ($size > 600) {
			$size = 600;
		}

		$url = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&margin=0&data=' . rawurlencode((string) $content);
		$ctx = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'timeout' => 8
			)
		));

		$binary = @file_get_contents($url, false, $ctx);
		if ($binary === false || strlen($binary) < 100) {
			throw new Exception('Unable to download QR image.');
		}

		$tmp = tempnam(sys_get_temp_dir(), 'qr_img_');
		if ($tmp === false) {
			throw new Exception('Unable to create temp QR file.');
		}

		$pngPath = $tmp . '.png';
		@unlink($tmp);
		if (file_put_contents($pngPath, $binary) === false) {
			throw new Exception('Unable to write temp QR image file.');
		}

		return $pngPath;
	}


	public function print_job()
	{
		$this->applyCorsHeaders();

		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$rawBody = $this->input->raw_input_stream;
		$payload = json_decode($rawBody, true);

		if (!is_array($payload)) {
			return $this->respond(400, array(
				'success' => false,
				'message' => 'Invalid JSON payload.'
			));
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		$connectorType = isset($payload['connector_type']) ? strtolower(trim((string) $payload['connector_type'])) : '';
		$printerTarget = isset($payload['printer_target']) ? trim((string) $payload['printer_target']) : '';
		$copies = isset($payload['copies']) ? (int) $payload['copies'] : 1;
		$feedLines = isset($payload['feed_lines']) ? (int) $payload['feed_lines'] : 3;
		$shouldCut = isset($payload['cut']) ? (bool) $payload['cut'] : true;
		$layoutMode = isset($payload['layout']) ? strtolower(trim((string) $payload['layout'])) : '';
		$orderData = (isset($payload['order']) && is_array($payload['order'])) ? $payload['order'] : null;
		$imageBase64 = isset($payload['image_base64']) ? trim((string) $payload['image_base64']) : '';
		$imageMode = isset($payload['image_mode']) ? strtolower(trim((string) $payload['image_mode'])) : 'bitImagecolumnformat';
		$isLayoutMode = ($layoutMode === 'prepared_order');
		$isImageLayoutMode = ($layoutMode === 'layout_image');

		$text = '';
		if (isset($payload['text']) && is_string($payload['text'])) {
			$text = $payload['text'];
		} elseif (isset($payload['lines']) && is_array($payload['lines'])) {
			$cleanLines = array();
			foreach ($payload['lines'] as $line) {
				$cleanLines[] = (string) $line;
			}
			$text = implode("\n", $cleanLines);
		}

		if ($connectorType === '') {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'connector_type is required.'
			));
		}

		if ($isLayoutMode && $orderData === null) {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'order object is required when layout is prepared_order.'
			));
		}

		if ($isImageLayoutMode && $imageBase64 === '') {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'image_base64 is required when layout is layout_image.'
			));
		}

		if (!$isLayoutMode && !$isImageLayoutMode && $text === '') {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'text (or lines) is required for text print mode.'
			));
		}

		if ($connectorType !== 'dummy' && $printerTarget === '') {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'printer_target is required for non-dummy connector.'
			));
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
					$connector = new \Mike42\Escpos\PrintConnectors\WindowsPrintConnector($printerTarget);
					break;

				case 'file':
					$connector = new \Mike42\Escpos\PrintConnectors\FilePrintConnector($printerTarget);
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
					return $this->respond(422, array(
						'success' => false,
						'message' => 'Unsupported connector_type. Use windows, file, network, or dummy.'
					));
			}

			$printer = new \Mike42\Escpos\Printer($connector);
			try {
				if ($isLayoutMode) {
					$this->printPreparedOrderLayout($printer, $orderData, $feedLines, $shouldCut);
				} elseif ($isImageLayoutMode) {
					$this->printImageLayout($printer, $imageBase64, $copies, $feedLines, $shouldCut, $imageMode);
				} else {
					for ($i = 0; $i < $copies; $i++) {
						$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
						$printer->text(rtrim($text) . "\n");
						$printer->feed($feedLines);

						if ($shouldCut) {
							$printer->cut();
						}
					}
				}
			} finally {
				try {
					$printer->close();
				} catch (Exception $closeEx) {
					// Ignore close errors to preserve original exception context.
				}
			}

			$result = array(
				'success' => true,
				'message' => 'Print job sent successfully.',
				'connector_type' => $connectorType,
				'printer_target' => $printerTarget,
				'copies' => $copies,
				'layout' => $isLayoutMode ? 'prepared_order' : ($isImageLayoutMode ? 'layout_image' : 'text'),
				'image_mode' => $isImageLayoutMode ? $imageMode : null
			);

			return $this->respond(200, $result);
		} catch (Exception $e) {
			return $this->respond(500, array(
				'success' => false,
				'message' => 'Print failed: ' . $e->getMessage()
			));
		}
	}

	private function printImageLayout($printer, $imageBase64, $copies, $feedLines, $shouldCut, $imageMode)
	{
		$imagePath = $this->decodeBase64ImageToTempFile($imageBase64);
		$deleteImagePath = true;

		try {
			$image = \Mike42\Escpos\EscposImage::load($imagePath, false, array('gd', 'imagick', 'native'));
			$mode = in_array($imageMode, array('bitimage', 'graphics', 'auto', 'bitimagecolumnformat', 'column8'), true)
				? $imageMode
				: 'bitimage';
			$columnModeSize = \Mike42\Escpos\Printer::IMG_DOUBLE_WIDTH | \Mike42\Escpos\Printer::IMG_DOUBLE_HEIGHT;
			

			for ($i = 0; $i < $copies; $i++) {
				$printer->initialize();
				$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);

				if ($mode === 'graphics') {
					$printer->graphics($image);
				} elseif ($mode === 'auto') {
					try {
						$printer->graphics($image);
					} catch (Exception $graphicsEx) {
						$printer->bitImage($image);
					}
				} elseif ($mode === 'bitimage') {
					$printer->bitImage($image);
				} else {
					// TM-U220 compatibility: ESC * with m=0 (8-dot, single density)
					$printer->bitImageColumnFormat($image, $columnModeSize);
				}

				$printer->feed($feedLines > 0 ? $feedLines : 2);
				if ($shouldCut) {
					$printer->cut();
				}
			}
		} finally {
			if ($deleteImagePath && is_file($imagePath)) {
				@unlink($imagePath);
			}
		}
	}

	private function decodeBase64ImageToTempFile($imageBase64)
	{
		$raw = $imageBase64;
		if (strpos($raw, ',') !== false) {
			$parts = explode(',', $raw, 2);
			$raw = $parts[1];
		}

		$binary = base64_decode($raw, true);
		if ($binary === false) {
			throw new Exception('Invalid image_base64 value.');
		}

		if (strlen($binary) > (8 * 1024 * 1024)) {
			throw new Exception('image_base64 is too large (max 8MB).');
		}

		$tmp = tempnam(sys_get_temp_dir(), 'prt_img_');
		if ($tmp === false) {
			throw new Exception('Unable to create temporary image file.');
		}

		$pngPath = $tmp . '.png';
		@unlink($tmp);

		if (file_put_contents($pngPath, $binary) === false) {
			throw new Exception('Unable to write temporary image file.');
		}

		return $pngPath;
	}

	private function printPreparedOrderLayout($printer, $order, $feedLines, $shouldCut)
	{
		$queueNumber = isset($order['queue_number']) ? (int) $order['queue_number'] : 0;
		$queueDisplay = isset($order['queue_number_display']) && trim((string) $order['queue_number_display']) !== ''
			? trim((string) $order['queue_number_display'])
			: ('Q-' . str_pad((string) $queueNumber, 3, '0', STR_PAD_LEFT));

		$tanggalRaw = isset($order['tanggal']) ? (string) $order['tanggal'] : '';
		$tanggalOrder = $this->formatDateForPrint($tanggalRaw);
		$printDate = date('d/m/Y H:i');

		$qrPayload = isset($order['qr_payload']) && trim((string) $order['qr_payload']) !== ''
			? trim((string) $order['qr_payload'])
			: (isset($order['id']) ? (string) $order['id'] : '0');

		$codeText = isset($order['id']) ? preg_replace('/\D+/', '', (string) $order['id']) : '0';
		if ($codeText === '') {
			$codeText = '0';
		}

		$items = isset($order['items']) && is_array($order['items']) ? $order['items'] : array();
		$copies = array(
			array('no' => 1, 'label' => 'Gudang - ' . $printDate, 'with_qr' => false),
			array('no' => 2, 'label' => 'QC - ' . $printDate, 'with_qr' => true)
		);

		foreach ($copies as $copy) {
			$printer->initialize();
			$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
			$printer->setEmphasis(true);
			$printer->text('COPY ' . $copy['no'] . ' - ' . $copy['label'] . "\n");
			$printer->setEmphasis(false);

			$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
			$printer->setTextSize(2, 2);
			$printer->text($queueDisplay . "\n");
			$printer->setTextSize(1, 1);

			$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
			$printer->text('Tanggal Order: ' . $tanggalOrder . "\n");
			$printer->text(str_repeat('-', 32) . "\n");
			$printer->text($this->twoColumn('Barang', 'Qty', 28, 4) . "\n");
			$printer->text(str_repeat('-', 32) . "\n");

			if (count($items) === 0) {
				$printer->text('Detail barang belum tersedia\n');
			} else {
				foreach ($items as $item) {
					$name = isset($item['name']) ? trim((string) $item['name']) : '-';
					$warna = isset($item['warna']) && trim((string) $item['warna']) !== '' ? (' ' . trim((string) $item['warna'])) : '';
					$fullName = trim($name . $warna);
					$qty = isset($item['qty']) ? (int) $item['qty'] : 0;

					$nameLines = $this->wrapText($fullName, 28);
					if (count($nameLines) === 0) {
						$nameLines = array('-');
					}

					foreach ($nameLines as $idx => $line) {
						$qtyCell = ($idx === 0) ? (string) $qty : '';
						$printer->text($this->twoColumn($line, $qtyCell, 28, 4) . "\n");
					}
				}
			}

			$printer->text(str_repeat('-', 32) . "\n");

			if ($copy['with_qr']) {
				$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
				try {
					$printer->qrCode($qrPayload, \Mike42\Escpos\Printer::QR_ECLEVEL_L, 4, \Mike42\Escpos\Printer::QR_MODEL_2);
				} catch (Exception $qrEx) {
					$printer->text('[QR gagal dibuat]\n');
				}
				$printer->text(str_pad($codeText, 6, '0', STR_PAD_LEFT) . "\n");
			}

			if ((int) $copy['no'] === 1) {
				$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
				$printer->text('Segera infokan jika barang habis/tidak tersedia\n');
			}

			$printer->feed($feedLines > 0 ? $feedLines : 2);
			if ($shouldCut) {
				$printer->cut();
			}
		}
	}

	private function formatDateForPrint($rawDate)
	{
		if ($rawDate === '') {
			return '-';
		}

		$time = strtotime($rawDate);
		if ($time === false) {
			return $rawDate;
		}

		return date('d/m/Y', $time);
	}

	private function twoColumn($left, $right, $leftWidth, $rightWidth)
	{
		$leftText = substr((string) $left, 0, $leftWidth);
		$rightText = substr((string) $right, 0, $rightWidth);
		return str_pad($leftText, $leftWidth, ' ') . str_pad($rightText, $rightWidth, ' ', STR_PAD_LEFT);
	}

	private function justifyRow($left, $right, $totalWidth, $spaceChar = '')
	{
		$leftText = (string) $left;
		$rightText = (string) $right;
		$spaceWidth = $totalWidth - strlen($leftText) - strlen($rightText);
		if ($spaceWidth < 0) {
			$spaceWidth = 0;
		}
		// return $leftText . sprintf("%" . $spaceWidth . "s", $spaceChar) . $rightText;
		return $leftText . str_repeat($spaceChar, $spaceWidth)  . $rightText;
	}

	private function justifyRowMultiWord($words = [], $totalWidth, $spaceChar = ' ')
	{
		if (!is_array($words) || count($words) === 0) {
			return str_repeat($spaceChar, $totalWidth);
		}

		$cleanWords = array_map('trim', $words);
		$cleanWords = array_filter($cleanWords, function ($word) {
			return $word !== '';
		});

		if (count($cleanWords) === 0) {
			return str_repeat($spaceChar, $totalWidth);
		}

		$combinedText = implode(' ', $cleanWords);
		if (strlen($combinedText) >= $totalWidth) {
			return substr($combinedText, 0, $totalWidth);
		}

		$remainingSpace = $totalWidth - strlen($combinedText);
		return $combinedText . str_repeat($spaceChar, $remainingSpace);
	}

	private function wrapText($text, $width)
	{
		$clean = trim((string) $text);
		if ($clean === '') {
			return array();
		}

		$wrapped = wordwrap($clean, $width, "\n", true);
		return explode("\n", $wrapped);
	}

	private function respond($statusCode, $body)
	{
		$this->output
			->set_status_header($statusCode)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($body));

		return;
	}

	private function maxCharSet($textSize, $pageWidth = 80)
	{
		if($pageWidth === 80){
			$maxChar = 48/$textSize;
		}else if($pageWidth === 58){
			$maxChar = 33/$textSize;
		}else if($pageWidth === 76){
			$maxChar = 46/$textSize;
		}else{
			$maxChar = 48/$textSize;
		}
		return $maxChar;
	}

	function gudang_queue()
	{

		
		$this->applyCorsHeaders();


		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$payload = json_decode($this->input->raw_input_stream, true);
		if (!is_array($payload)) {
			return $this->respond(400, array(
				'success' => false,
				'message' => 'Invalid JSON payload.'
			));
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		require_once APPPATH . 'libraries/Xprinter_custom.php';

		$orderId = isset($payload['id']) ? trim((string) $payload['id']) : '';
		$queueDisplay = isset($payload['queue_number_display']) && trim((string) $payload['queue_number_display']) !== ''
			? trim((string) $payload['queue_number_display'])
			: ('Q-' . str_pad((string) (isset($payload['queue_number']) ? (int) $payload['queue_number'] : 0), 3, '0', STR_PAD_LEFT));
		$tanggalOrder = isset($payload['tanggal']) ? $this->formatDateForPrint((string) $payload['tanggal']) : date('d/m/Y');
		$is_priority = isset($payload['is_priority']) ? (bool) $payload['is_priority'] : false;

		$itemsToPrint = array();
		if (isset($payload['items']) && is_array($payload['items'])) {
			foreach ($payload['items'] as $item) {
				if (!is_array($item)) {
					continue;
				}

				$name = isset($item['nama_barang']) ? trim((string) $item['nama_barang']) : (isset($item['name']) ? trim((string) $item['name']) : '-');
				$warna = isset($item['nama_warna']) ? trim((string) $item['nama_warna']) : (isset($item['warna']) ? trim((string) $item['warna']) : '');
				$qtyRaw = isset($item['subqty']) ? (string) $item['subqty'] : (isset($item['qty']) ? (string) $item['qty'] : '0');
				$qtyNumber = is_numeric($qtyRaw) ? (float) $qtyRaw : 0;
				$qtyLabel = ((float) ((int) $qtyNumber) === $qtyNumber)
					? (string) ((int) $qtyNumber)
					: rtrim(rtrim(number_format($qtyNumber, 2, '.', ''), '0'), '.');

				$itemsToPrint[] = array(
					'name' => $name,
					'warna' => $warna,
					'qty' => $qtyLabel
				);
			}
		}

		if (count($itemsToPrint) === 0) {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'items is required and must contain at least one row.'
			));
		}

		$printerTarget = isset($payload['printer_target']) && trim((string) $payload['printer_target']) !== ''
			? trim((string) $payload['printer_target'])
			: $this->network_default;
		
		$host = $printerTarget;
		$port = isset($payload['port']) ? (int) $payload['port'] : 9100;
		$connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($host, $port);

		$printer = new Xprinter_custom($connector);

		//============================GUDANG======================================

		$maxChars = $this->maxCharSet(1); // Assuming text size 1 for this example

		$printer->initialize();
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setTextSize(1, 1);
		$printer->text("GUDANG".($is_priority ? "- PRIORITY" : "")." \n");

		// $printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setEmphasis(true);
		$printer->text('Nomor Order :'.$queueDisplay."\n");
		$printer->setEmphasis(false);
		$printer->text('Tanggal Order :'.$tanggalOrder."\n");
		$printer->text('Tanggal Cetak :'.date('d/m/Y H:i:s')."\n");
		
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setTextSize(1, 1);
		$printer->feed();
		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text($this->justifyRow('Barang', 'Qty', 45," ") . "\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");


		$printer->setLineSpacing(80); 

		foreach ($itemsToPrint as $idx => $item) {
			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$warna = isset($item['warna']) && trim((string) $item['warna']) !== '' ? (' ' . trim((string) $item['warna'])) : '';
			$fullName = trim(($idx+1).". ".($name). ($warna));
			$qty = isset($item['qty']) ? (string) $item['qty'] : '0';

			$jName = strlen($fullName);
			$nameLines = [];
			if($jName > 43){
				$splitChar = isset($fullName[42]) ? $fullName[42] : '';
				$nameLines[0] = substr($fullName, 0, 42).(trim($splitChar) === '' ? ' ' : '-');
				$nameLines[1] = substr($fullName, 42);
			}else{
				$nameLines[0] = $fullName;
			}

			foreach ($nameLines as $idx => $line) {
				if($idx === 0) {
					$text = $this->justifyRow(($line), (string) $qty, ($maxChars-2), " ");
				}else{
					$text = str_repeat(" ",3).$line;
				}
				$printer->text($text."\n");
			}
				
			
		}
		

		$printer->setLineSpacing(); 

		
		$feedLines = 3;
		$printer->feed($feedLines > 0 ? $feedLines : 2);
		$printer->cut();

		//============================QC======================================
		$printer->initialize();
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setTextSize(1, 1);
		$printer->text("QC".($is_priority ? "- PRIORITY" : ""). "\n");

		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		
		$printer->setEmphasis(true);
		$printer->text('Nomor Order :'.$queueDisplay."\n");
		$printer->setEmphasis(false);
		$printer->text('Tanggal Order :'.$tanggalOrder."\n");
		$printer->text('Tanggal Cetak :'.date('d/m/Y H:i:s')."\n");
		
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		
		$printer->feed();
		$qrString = $orderId !== '' ? $orderId : $queueDisplay;
		$qrString = str_pad($qrString, 6, '0', STR_PAD_LEFT);
		$printer->forceQrCode($qrString, 8);
		$printer->setTextSize(2, 2);
		$printer->text($qrString."\n");

		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setTextSize(1, 1);	
		$printer->feed();
		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text($this->justifyRow('Barang', 'Qty', 36," ") . "\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");

		$printer->setLineSpacing(80); 
		$printer->setTextSize(1, 2);

		foreach ($itemsToPrint as $idx => $item) {
			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$warna = isset($item['warna']) && trim((string) $item['warna']) !== '' ? (' ' . trim((string) $item['warna'])) : '';
			$fullName = trim(($idx+1).". ".($name). ($warna));
			$qty = isset($item['qty']) ? (string) $item['qty'] : '0';

			$jName = strlen($fullName);
			$nameLines = [];
			if($jName > 33){
				$splitChar = isset($fullName[32]) ? $fullName[32] : '';
				$nameLines[0] = substr($fullName, 0, 32).(trim($splitChar) === '' ? ' ' : '-');
				$nameLines[1] = substr($fullName, 32);
			}else{
				$nameLines[0] = $fullName;
			}

			foreach ($nameLines as $idx => $line) {
				if($idx === 0) {
					$text = $this->justifyRow(($line), (string) $qty, 35, " ");
				}else{
					$text = str_repeat(" ",3).$line;
				}
				$printer->text($text."\n");
			}
		}
		
		$feedLines = 3;
		$printer->feed($feedLines > 0 ? $feedLines : 2);
		$printer->cut();
		$printer->close();



		$result = array(
			'status' => 'success',
			'success' => true,
			'message' => 'Print job sent successfully.',
			'connector_type' => "network",
			'printer_target' => $printerTarget,
			'layout' => 'text',
			'image_mode' => null
		);

		return $this->respond(200, $result);

		/* return $this->respond(200, array(
			'success' => true,
			'message' => 'Print queue endpoint is a placeholder and does not perform any action.'
		)); */

		



	}

	function order_queue()
	{
		
		/**
		 * Example payload for order_queue:
		 * {
		 *   "id": "123",
		 *   "customer_name": "Budi Santoso",
		 *   "customer_phone": "081234567890",
		 *   "queue_number": 27,
		 *   "queue_number_display": "A-027",
		 *   "tanggal": "2026-06-25",
		 *   "printer_target": "192.168.10.229",
		 *   "port": 9100,
		 *   "company": {
		 *    "name": "Tamatex",
		 *    "address": "Jl. Mayor Sunarya, No 22",
		 *    "city": "Bandung",
		 *    "phone": "0812 1100 6459",
		 *    "rekening_bank": "BCA 1234567890"
		 *   },
		 *   "items": [
		 *     {
		 *       "nama_barang": "Kemeja Oxford",
		 *       "nama_warna": "Navy",
		 *       "subqty": "2",
		 *       "harga_jual": 175000
		 *     },
		 *     {
		 *       "nama_barang": "Celana Chino",
		 *       "nama_warna": "Khaki",
		 *       "subqty": "1",
		 *       "harga_jual": 220000
		 *     }
		 *   ]
		 * }
		 */
		
		$this->applyCorsHeaders();


		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$payload = json_decode($this->input->raw_input_stream, true);
		if (!is_array($payload)) {
			return $this->respond(400, array(
				'success' => false,
				'message' => 'Invalid JSON payload.'
			));
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		require_once APPPATH . 'libraries/Xprinter_custom.php';

		$orderId = isset($payload['id']) ? trim((string) $payload['id']) : '';
		$customerName = isset($payload['customer_name']) ? trim((string) $payload['customer_name']) : '';
		$customerPhone = isset($payload['customer_phone']) ? trim((string) $payload['customer_phone']) : '';
		$queueDisplay = isset($payload['queue_number_display']) && trim((string) $payload['queue_number_display']) !== ''
			? trim((string) $payload['queue_number_display'])
			: ('Q-' . str_pad((string) (isset($payload['queue_number']) ? (int) $payload['queue_number'] : 0), 3, '0', STR_PAD_LEFT));
		$tanggalOrder = isset($payload['tanggal']) ? $this->formatDateForPrint((string) $payload['tanggal']) : date('d/m/Y');

		$companyName = isset($payload['company']['name']) ? trim((string) $payload['company']['name']) : '';
		$companyAddress = isset($payload['company']['address']) ? trim((string) $payload['company']['address']) : '';
		$companyCity = isset($payload['company']['city']) ? trim((string) $payload['company']['city']) : '';
		$companyPhone = isset($payload['company']['phone']) ? trim((string) $payload['company']['phone']) : '';
		$companyRekening = isset($payload['company']['rekening_bank']) ? trim((string) $payload['company']['rekening_bank']) : '';
		
		$itemsToPrint = array();
		if (isset($payload['items']) && is_array($payload['items'])) {
			foreach ($payload['items'] as $item) {
				if (!is_array($item)) {
					continue;
				}

				$name = isset($item['nama_barang']) ? trim((string) $item['nama_barang']) : (isset($item['name']) ? trim((string) $item['name']) : '-');
				$warna = isset($item['nama_warna']) ? trim((string) $item['nama_warna']) : (isset($item['warna']) ? trim((string) $item['warna']) : '');
				$qtyRaw = isset($item['subqty']) ? (string) $item['subqty'] : (isset($item['qty']) ? (string) $item['qty'] : '0');
				$qtyNumber = is_numeric($qtyRaw) ? (float) $qtyRaw : 0;
				$qtyLabel = ((float) ((int) $qtyNumber) === $qtyNumber)
					? (string) ((int) $qtyNumber)
					: rtrim(rtrim(number_format($qtyNumber, 2, '.', ''), '0'), '.');

				$itemsToPrint[] = array(
					'name' => $name,
					'warna' => $warna,
					'qty' => $qtyLabel,
					'hargajual' => isset($item['harga_jual']) ? (float) $item['harga_jual'] : 0,
				);
			}
		}

		if (count($itemsToPrint) === 0) {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'items is required and must contain at least one row.'
			));
		}

		$printerTarget = isset($payload['printer_target']) && trim((string) $payload['printer_target']) !== ''
			? trim((string) $payload['printer_target'])
			: $this->network_default;
		
		$host = $printerTarget;
		$port = isset($payload['port']) ? (int) $payload['port'] : 9100;
		$connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($host, $port);

		$printer = new Xprinter_custom($connector);

		$maxChars = $this->maxCharSet(1); // Assuming text size 1 for this example

		$printer->initialize();
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		
		$printer->setTextSize(1, 1);
		$printer->text($companyName."\n");
		$printer->text($companyAddress."\n");
		$printer->text($companyCity."\n");
		$printer->text($companyPhone."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$printer->text("Nomor Order\n");
		$printer->setTextSize(4, 4);
		$printer->setEmphasis(true);
		$printer->text($queueDisplay);
		$printer->setEmphasis(false);
		$printer->feed();

		$printer->setTextSize(1, 1);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->feed();
		$printer->text('Tanggal : '.$tanggalOrder."\n");
		$printer->text('Nama    : '.$customerName."\n");
		$printer->text('Telepon : '.$customerPhone."\n");
		
		$printer->text(str_repeat('-', $maxChars) . "\n");
		// $printer->text($this->justifyRow('Barang', 'Qty', $maxChars," ") . "\n");
		$text = $this->justifyRow('BARANG', 'SUBTOTAL', $maxChars," ");
		$printer->text($text."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");

		$printer->setLineSpacing(80); 
		$total = 0;
		foreach ($itemsToPrint as $idx => $item) {
			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$warna = isset($item['warna']) && trim((string) $item['warna']) !== '' ? (' ' . trim((string) $item['warna'])) : '';
			$fullName = trim(($idx+1).". ".($name));
			$qty = isset($item['qty']) ? (string) $item['qty'] : '0';
			$harga = isset($item['hargajual']) ? 'Rp '.number_format((float) $item['hargajual'], 0, ',', '.') : '0';

			$subtotal = isset($item['hargajual']) ? ((float) $item['hargajual'] * (float) $qty) : 0;
			$total += $subtotal;
			$subtotal = number_format($subtotal, 0, ',', '.');


			$printer->text(strtoupper($fullName)."\n");
			$textQty = str_repeat(" ",3).$qty;
			$text = $this->justifyRow($textQty." x ".$harga, $subtotal, ($maxChars), " ");
			$printer->text($text."\n");


			/* $nameLines = [];
			$jName = strlen($fullName);

			if($jName > 43){
				$splitChar = isset($fullName[20]) ? $fullName[20] : '';
				$nameLines[0] = substr($fullName, 0, 20).(trim($splitChar) === '' ? ' ' : '-');
				$nameLines[1] = substr($fullName, 20);
			}else{
				$nameLines[0] = $fullName;
			}

			
			foreach ($nameLines as $idx => $line) {
				if($idx === 0) {
					$textBarang = $nameLines[0];
					$sisaSpace = 25 - strlen($textBarang);
					if($sisaSpace < 0) $sisaSpace = 0;
					$printer->text($textBarang);
					$printer->text(str_repeat(" ",$sisaSpace));

					$textQty = (string) $qty;
					$sisaSpaceQty = 5 - strlen($textQty);
					if($sisaSpace < 0) $sisaSpace = 0;
					$printer->text(str_repeat(" ",$sisaSpaceQty));
					$printer->text($textQty);

					$textHarga = number_format($subtotal, 0, ',', '.');
					$sisaSpaceHarga = 17 - strlen($textHarga);
					$printer->text(str_repeat(" ",$sisaSpaceHarga));
					$printer->text($textHarga);


				}else{
					$text = str_repeat(" ",3).$line;
					$printer->text($text);
				}

				$printer->text("\n");
				
			} */
		}

		$printer->setLineSpacing(); 
		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->setTextSize(1, 2);
		$printer->text(str_repeat(' ', 25));
		
		$printer->setEmphasis(true);
		$printer->text('TOTAL');
		$sisaSpaceTotal = 17 - strlen('Rp '.number_format($total, 0, ',', '.'));
		if($sisaSpaceTotal < 0) $sisaSpaceTotal = 0;
		$printer->text(str_repeat(' ', $sisaSpaceTotal));
		$printer->text('Rp '.number_format($total, 0, ',', '.'));
		$printer->setEmphasis(false);
		
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->setTextSize(1, 1);
		$printer->feed();
		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text("Transfer melalui : ".$companyRekening."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->feed();
		$printer->setTextSize(1, 1);
		$printer->text("Pastikan kembali pesanan Anda\n");
		$printer->text("Barang yang sudah dibeli tidak dapat ditukar/dikembalikan\n");
		$printer->text(date('d/m/Y H:i:s') . "\n");
		$printer->feed();

		
		$feedLines = 3;
		$printer->feed($feedLines > 0 ? $feedLines : 2);
		$printer->cut();
		$printer->close();

		


		$result = array(
			'status' => 'success',
			'success' => true,
			'message' => 'Print job sent successfully.',
			'connector_type' => "network",
			'printer_target' => $printerTarget,
			'layout' => 'text',
			'image_mode' => null
		);

		return $this->respond(200, $result);

		/* return $this->respond(200, array(
			'success' => true,
			'message' => 'Print queue endpoint is a placeholder and does not perform any action.'
		)); */

		



	}

	function order_queue_grouped()
	{
		/**
		 * Example payload for order_queue:
		 * {
		 *   "id": "123",
		 *   "customer_name": "Budi Santoso",
		 *   "customer_phone": "081234567890",
		 *   "queue_number": 27,
		 *   "queue_number_display": "A-027",
		 *   "tanggal": "2026-06-25",
		 *   "printer_target": "192.168.10.229",
		 *   "port": 9100,
		 *   "company": {
		 *    "name": "Tamatex",
		 *    "address": "Jl. Mayor Sunarya, No 22",
		 *    "city": "Bandung",
		 *    "phone": "0812 1100 6459",
		 *    "rekening_bank": "BCA 1234567890"
		 *   },
		 *   "items": [
		 *     {
		 *       "nama_barang": "Kemeja Oxford",
		 *       "nama_warna": "Navy",
		 *       "subqty": "2",
		 *       "harga_jual": 175000
		 *     },
		 *     {
		 *       "nama_barang": "Celana Chino",
		 *       "nama_warna": "Khaki",
		 *       "subqty": "1",
		 *       "harga_jual": 220000
		 *     }
		 *   ]
		 * }
		 */
		
		$this->applyCorsHeaders();


		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$payload = json_decode($this->input->raw_input_stream, true);
		if (!is_array($payload)) {
			return $this->respond(400, array(
				'success' => false,
				'message' => 'Invalid JSON payload.'
			));
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		require_once APPPATH . 'libraries/Xprinter_custom.php';

		$orderId = isset($payload['id']) ? trim((string) $payload['id']) : '';
		$customerName = isset($payload['customer_name']) ? trim((string) $payload['customer_name']) : '';
		$customerPhone = isset($payload['customer_phone']) ? trim((string) $payload['customer_phone']) : '';
		$queueDisplay = isset($payload['queue_number_display']) && trim((string) $payload['queue_number_display']) !== ''
			? trim((string) $payload['queue_number_display'])
			: ('Q-' . str_pad((string) (isset($payload['queue_number']) ? (int) $payload['queue_number'] : 0), 3, '0', STR_PAD_LEFT));
		$tanggalOrder = isset($payload['tanggal']) ? $this->formatDateForPrint((string) $payload['tanggal']) : date('d/m/Y');

		$companyName = isset($payload['company']['name']) ? trim((string) $payload['company']['name']) : '';
		$companyAddress = isset($payload['company']['address']) ? trim((string) $payload['company']['address']) : '';
		$companyCity = isset($payload['company']['city']) ? trim((string) $payload['company']['city']) : '';
		$companyPhone = isset($payload['company']['phone']) ? trim((string) $payload['company']['phone']) : '';
		$ongkosKirim = isset($payload['ongkos_kirim']) ? (float) $payload['ongkos_kirim'] : 0;
		$nama_rekening = isset($payload['bank']['nama_rekening']) ? trim((string) $payload['bank']['nama_rekening']) : '';
		$no_rek_bank = isset($payload['bank']['no_rek_bank']) ? trim((string) $payload['bank']['no_rek_bank']) : '';
		$nama_bank = isset($payload['bank']['nama_bank']) ? trim((string) $payload['bank']['nama_bank']) : '';

		$companyRekening = $nama_rekening !== '' && $no_rek_bank !== '' && $nama_bank !== ''
			? ($nama_rekening . ' - ' . $no_rek_bank . ' (' . $nama_bank . ')')
			: '';

		$itemsToPrint = array();
		if (isset($payload['grouped_items']) && is_array($payload['grouped_items']) ) {
			foreach ($payload['grouped_items'] as $item) {
				$colorsToPrint = array();
				if (!is_array($item)) {
					continue;
				}

				if(!isset($item['warna_list']) && !is_array($item['warna_list'])) {
					continue;
				}
				
				foreach($item['warna_list'] as $colorItem) {
					$colorsToPrint[] = array(
						'warna_id' => $colorItem['warna_id'],
						'nama_warna' => $colorItem['nama_warna'],
						'qty' => isset($colorItem['qty']) ? (int) $colorItem['qty'] : 0,
						'jumlah_roll' => isset($colorItem['jumlah_roll']) ? (int) $colorItem['jumlah_roll'] : 0,
						'harga_jual' => isset($colorItem['harga_jual']) ? (float) $colorItem['harga_jual'] : 0,
					);
				}

				$itemsToPrint[] = array(
					'name' => $item['nama_barang'],
					'warna_list' => $colorsToPrint,
				);
			}
		}

		if (count($itemsToPrint) === 0) {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'items is required and must contain at least one row.',
				'items_to_print' => $itemsToPrint
			));
		}

		$printerTarget = isset($payload['printer_target']) && trim((string) $payload['printer_target']) !== ''
			? trim((string) $payload['printer_target'])
			: $this->network_default;
		
		$host = $printerTarget;
		$port = isset($payload['port']) ? (int) $payload['port'] : 9100;
		$connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($host, $port);

		$printer = new Xprinter_custom($connector);

		$maxChars = $this->maxCharSet(1); // Assuming text size 1 for this example

		$printer->initialize();
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		
		$printer->setTextSize(1, 1);
		$printer->text($companyName."\n");
		$printer->text($companyAddress);
		$printer->text(($companyCity !="" ? ", ".$companyCity : "")."\n");
		$printer->text($companyPhone."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$printer->text("Nomor Order\n");
		$printer->setTextSize(4, 4);
		$printer->setEmphasis(true);
		$printer->text($queueDisplay);
		$printer->setEmphasis(false);
		$printer->feed();

		$printer->setTextSize(1, 1);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->feed();
		$printer->text('Tanggal : '.$tanggalOrder."\n");
		$printer->text('Nama    : '.$customerName."\n");
		$printer->text('Telepon : '.$customerPhone."\n");
		
		$printer->text(str_repeat('-', $maxChars) . "\n");
		// $printer->text($this->justifyRow('Barang', 'Qty', $maxChars," ") . "\n");
		$text = $this->justifyRow('BARANG', 'SUBTOTAL', $maxChars," ");
		$printer->text($text."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");


		$printer->setLineSpacing(80); 
		$total = 0;

		foreach ($itemsToPrint as $idx => $item) {
			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$printer->text(($idx+1).". ".strtoupper($name)."\n");
			if(isset($item['warna_list']) && is_array($item['warna_list'])) {				
				foreach($item['warna_list'] as $colorItem) {
					$warna = isset($colorItem['nama_warna']) ? trim((string) $colorItem['nama_warna']) : '';
					$qty = isset($colorItem['qty']) ? (string) $colorItem['qty'] : '0';
					$harga = isset($colorItem['harga_jual']) ? number_format((float) $colorItem['harga_jual'], 0, ',', '.') : '0';
					$subtotal = isset($colorItem['harga_jual']) ? ((float) $colorItem['harga_jual'] * (float) $qty) : 0;
					$total += $subtotal;

					$warna = trim($warna);
					$warnaText = str_repeat(" ",4).str_pad($warna, 20, ' ', STR_PAD_RIGHT);
					$leftSec = strtoupper($warnaText)." " .$qty . " x " . $harga;
					$text = $this->justifyRow($leftSec, number_format($subtotal, 0, ',', '.'), $maxChars, " ");
					$printer->text($text."\n");
				}
			}
		}
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);

		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$text = $this->justifyRow('Subtotal', number_format($total, 0, ',', '.'), $maxChars, " ");
		$printer->text($text);
		$printer->feed();
		$total += $ongkosKirim;
		if($ongkosKirim > 0) {
			$text = $this->justifyRow('Ongkos Kirim', number_format($ongkosKirim, 0, ',', '.'), $maxChars, " ");
			$printer->text($text);
			$printer->feed();
		}
		
		$printer->text(str_repeat('=', $maxChars) . "\n");
		$printer->setTextSize(1, 2);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->setEmphasis(true);
		$text = $this->justifyRow('TOTAL', 'Rp '.number_format($total, 0, ',', '.'), $maxChars, " ");
		$printer->text($text);
		$printer->setEmphasis(false);
		 
		$printer->setTextSize(1, 1);
		$printer->text(str_repeat('=', $maxChars) . "\n");
		

		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->setTextSize(1, 1);
		$printer->feed();
		$printer->text("Transfer melalui : \n");
		$printer->text("Bank ".$nama_bank." - ".$no_rek_bank."\n");
		$printer->text($nama_rekening."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setLineSpacing(60);
		$printer->feed();
		$printer->setTextSize(1, 1);
		$printer->text("Pastikan kembali pesanan Anda\n");
		$printer->text("Barang yang sudah dibeli tidak dapat ditukar/dikembalikan\n");
		$printer->text(date('d/m/Y H:i:s') . "\n");
		$printer->feed();

		
		$feedLines = 3;
		$printer->feed($feedLines > 0 ? $feedLines : 2);
		$printer->cut();
		$printer->close();

		


		$result = array(
			'status' => 'success',
			'success' => true,
			'message' => 'Print job sent successfully.',
			'connector_type' => "network",
			'printer_target' => $printerTarget,
			'layout' => 'text',
			'item_to_print' => $itemsToPrint,
			'image_mode' => null
		);

		return $this->respond(200, $result);

		/* return $this->respond(200, array(
			'success' => true,
			'message' => 'Print queue endpoint is a placeholder and does not perform any action.'
		)); */

		



	}

	function invoice_queue()
	{
		
		/**
		 * Example payload for order_queue:
		 * {
		 *   "id": "123",
		 *   "customer_name": "Budi Santoso",
		 *   "customer_phone": "081234567890",
		 *   "queue_number": 27,
		 *   "queue_number_display": "A-027",
		 *   "tanggal": "2026-06-25",
		 *   "printer_target": "192.168.10.229",
		 *   "port": 9100,
		 *   "company": {
		 *    "name": "Tamatex",
		 *    "address": "Jl. Mayor Sunarya, No 22",
		 *    "city": "Bandung",
		 *    "phone": "0812 1100 6459",
		 *    "rekening_bank": "BCA 1234567890"
		 *   },
		 *   "items": [
		 *     {
		 *       "nama_barang": "Kemeja Oxford",
		 *       "nama_warna": "Navy",
		 *       "subqty": "2",
		 *       "harga_jual": 175000
		 *     },
		 *     {
		 *       "nama_barang": "Celana Chino",
		 *       "nama_warna": "Khaki",
		 *       "subqty": "1",
		 *       "harga_jual": 220000
		 *     }
		 *   ]
		 * }
		 */
		
		$this->applyCorsHeaders();


		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$payload = json_decode($this->input->raw_input_stream, true);
		if (!is_array($payload)) {
			return $this->respond(400, array(
				'success' => false,
				'message' => 'Invalid JSON payload.'
			));
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		require_once APPPATH . 'libraries/Xprinter_custom.php';

		$orderId = isset($payload['id']) ? trim((string) $payload['id']) : '';

		// ========================== customers ==========================
		$customerName = isset($payload['customer_name']) ? trim((string) $payload['customer_name']) : '';
		$customerPhone = isset($payload['customer_phone']) ? trim((string) $payload['customer_phone']) : '';
		$queueDisplay = isset($payload['queue_number_display']) && trim((string) $payload['queue_number_display']) !== ''
			? trim((string) $payload['queue_number_display'])
			: ('Q-' . str_pad((string) (isset($payload['queue_number']) ? (int) $payload['queue_number'] : 0), 3, '0', STR_PAD_LEFT));
		$tanggalOrder = isset($payload['tanggal']) ? $this->formatDateForPrint((string) $payload['tanggal']) : date('d/m/Y');
		$noInvoice = isset($payload['no_invoice']) ? trim((string) $payload['no_invoice']) : '-';
		$kasirName = isset($payload['kasir']) ? trim((string) $payload['kasir']) : '-';

		// ========================== company ==========================
		$companyName = isset($payload['company']['name']) ? trim((string) $payload['company']['name']) : '';
		$companyAddress = isset($payload['company']['address']) ? trim((string) $payload['company']['address']) : '';
		$companyCity = isset($payload['company']['city']) ? trim((string) $payload['company']['city']) : '';
		$companyPhone = isset($payload['company']['phone']) ? trim((string) $payload['company']['phone']) : '';
		$companyRekening = isset($payload['company']['rekening_bank']) ? trim((string) $payload['company']['rekening_bank']) : '';
		$ongkosKirim = isset($payload['ongkos_kirim']) ? (float) $payload['ongkos_kirim'] : 0;

		// ========================== payments ==========================
		$payments = isset($payload['payments']) && is_array($payload['payments']) ? $payload['payments'] : array();

		$image_link = isset($payload['image_link']) ? trim((string) $payload['image_link']) : realpath(APPPATH . '../../images/logo-tamatex.jpg');;

		$itemsToPrint = array();
		if (isset($payload['items']) && is_array($payload['items'])) {
			foreach ($payload['items'] as $item) {
				if (!is_array($item)) {
					continue;
				}

				$name = isset($item['nama_barang']) ? trim((string) $item['nama_barang']) : (isset($item['name']) ? trim((string) $item['name']) : '-');
				$warna = isset($item['nama_warna']) ? trim((string) $item['nama_warna']) : (isset($item['warna']) ? trim((string) $item['warna']) : '');
				$qtyRaw = isset($item['subqty']) ? (string) $item['subqty'] : (isset($item['qty']) ? (string) $item['qty'] : '0');
				$qtyNumber = is_numeric($qtyRaw) ? (float) $qtyRaw : 0;
				$qtyLabel = ((float) ((int) $qtyNumber) === $qtyNumber)
					? (string) ((int) $qtyNumber)
					: rtrim(rtrim(number_format($qtyNumber, 2, '.', ''), '0'), '.');

				$itemsToPrint[] = array(
					'name' => $name,
					'warna' => $warna,
					'qty' => $qtyLabel,
					'hargajual' => isset($item['harga_jual']) ? (float) $item['harga_jual'] : 0,
				);
			}
		}

		if (count($itemsToPrint) === 0) {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'items is required and must contain at least one row.'
			));
		}

		$printerTarget = isset($payload['printer_target']) && trim((string) $payload['printer_target']) !== ''
			? trim((string) $payload['printer_target'])
			: $this->network_default;
		
		$host = $printerTarget;
		$port = isset($payload['port']) ? (int) $payload['port'] : 9100;
		$connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($host, $port);

		$printer = new Xprinter_custom($connector);

		$maxCharB = 40;
		$maxCharA = 33;

		$printer->initialize();
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);

		//=========================print logo image===========
		$lockedSize = $this->get_locked_column_mode_size();
        $fpath = \Mike42\Escpos\EscposImage::load($image_link, false);
        $this->print_column_8dot_with_pacing($printer, $fpath, $lockedSize);

		//=========================print company info===========		
		$printer->text($companyAddress."\n");
		$printer->text($companyCity."\n");
		$printer->text($companyPhone."\n");

		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->text(str_repeat('-', $maxCharA) . "\n");
		
		$printer->text("INVOICE\n");
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->text($noInvoice."\n");
		$printer->feed();

		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$text= $this->justifyRow('Kasir : '.$kasirName, "Tanggal : ".$tanggalOrder, $maxCharB, " ");
		$printer->text($text."\n");
		$printer->text($customerName."\n");
		$printer->text($customerPhone."\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->text(str_repeat('-', $maxCharA) . "\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$text = $this->justifyRow('Barang (Yard/Kg)', 'Sub Total', $maxCharB," ");
		$printer->text($text."\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->text(str_repeat('-', $maxCharA) . "\n");
		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);

		$total = 0;
		foreach ($itemsToPrint as $idx => $item) {
			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$warna = isset($item['warna']) && trim((string) $item['warna']) !== '' ? (' ' . trim((string) $item['warna'])) : '';
			$fullName = trim(($idx+1).". ".($name)." ".$warna);
			$qty = isset($item['qty']) ? (string) $item['qty'] : '0';
			$harga = isset($item['hargajual']) ? 'Rp '.number_format((float) $item['hargajual'], 0, ',', '.') : '0';

			$subtotal = isset($item['hargajual']) ? ((float) $item['hargajual'] * (float) $qty) : 0;
			$total += $subtotal;
			$subtotal = number_format($subtotal, 0, ',', '.');


			$printer->text(strtoupper($fullName)."\n");
			$textQty = str_repeat(" ",3).$qty;
			$text = $this->justifyRow($textQty." x ".$harga, $subtotal, ($maxCharB), " ");
			$printer->text($text."\n");

		}

		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_A);
		$printer->text(str_repeat('_', $maxCharA) . "\n");

		
		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);

		if($ongkosKirim > 0) {
			$text = $this->justifyRow('Subtotal', number_format($total, 0, ',', '.'), $maxCharB, " ");
			$printer->text($text);
			$printer->feed();

			$total += $ongkosKirim;
			$text = $this->justifyRow('Ongkos Kirim', number_format($ongkosKirim, 0, ',', '.'), $maxCharB, " ");
			$printer->text($text);
			$printer->feed();
		}
		
		$text = $this->justifyRow('Total', number_format($total, 0, ',', '.'), $maxCharB," ");
		$printer->text($text."\n");

		$total_payment = 0;
		foreach ($payments as $payment) {
			$total_payment += isset($payment['amount']) ? (float) $payment['amount'] : 0;
			$paymentMethod = isset($payment['method']) ? trim((string) $payment['method']) : '';
			$paymentAmount = isset($payment['amount']) ? (float) $payment['amount'] : 0;

			$text = $this->justifyRow('Bayar '."($paymentMethod)", number_format($paymentAmount, 0, ',', '.'), $maxCharB," ");
			$printer->text($text."\n");
		}

		$text = $this->justifyRow('Kembalian ', number_format($paymentAmount - $total, 0, ',', '.'), $maxCharB," ");
		$printer->text($text);
		$printer->feed(2);

		$printer->selectPrintMode(\Mike42\Escpos\Printer::FONT_B);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);

		
		$printer->text("Domo Arigato Gozaimasu!\n");
		
		$qrString = 'https://linktr.ee/tamatex?utm_source=qr_code';
		$qrImage = isset($payload['qr_link']) ? trim((string) $payload['qr_link']) : realpath(APPPATH . '../../images/qrcode_tamatex_75.png');
		$lockedSizeQR = $this->get_locked_column_mode_size();
        $fpathQR = \Mike42\Escpos\EscposImage::load($qrImage, false);
        $this->print_column_8dot_with_pacing($printer, $fpathQR, $lockedSizeQR);

		// $this->printQrCodeWithFallback($printer, $qrString, 6, 220);

		$printer->text("Barang yang sudah dibeli\n tidak dapat ditukar");
		$printer->feed();

		
		$feedLines = 3;
		$printer->feed($feedLines > 0 ? $feedLines : 2);
		$printer->cut();
		$printer->close();



		$result = array(
			'status' => 'success',
			'success' => true,
			'message' => 'Print job sent successfully.',
			'connector_type' => "network",
			'printer_target' => $printerTarget,
			'layout' => 'text',
			'image_mode' => null
		);

		return $this->respond(200, $result);

		/* return $this->respond(200, array(
			'success' => true,
			'message' => 'Print queue endpoint is a placeholder and does not perform any action.'
		)); */

		



	}

	function restaurant_invoice_test()
	{
		$this->applyCorsHeaders();

		if ($this->isOptionsRequest()) {
			return;
		}

		if (strtoupper($this->input->method(TRUE)) !== 'POST') {
			return $this->respond(405, array(
				'success' => false,
				'message' => 'Only POST method is allowed.'
			));
		}

		$payload = json_decode($this->input->raw_input_stream, true);
		if (!is_array($payload)) {
			$payload = array();
		}

		$examplePath = APPPATH . 'controllers/restaurant_example_data.json';
		if (!is_file($examplePath)) {
			return $this->respond(500, array(
				'success' => false,
				'message' => 'restaurant_example_data.json not found.'
			));
		}

		$exampleRaw = file_get_contents($examplePath);
		$invoice = json_decode($exampleRaw, true);
		if (!is_array($invoice)) {
			return $this->respond(500, array(
				'success' => false,
				'message' => 'restaurant_example_data.json contains invalid JSON.'
			));
		}

		if (isset($payload['invoice']) && is_array($payload['invoice'])) {
			$invoice = array_replace_recursive($invoice, $payload['invoice']);
		}

		if (!$this->bootstrapEscpos()) {
			return;
		}

		$connectorType = isset($payload['connector_type']) ? strtolower(trim((string) $payload['connector_type'])) : 'network';
		$printerTarget = isset($payload['printer_target']) ? trim((string) $payload['printer_target']) : $this->network_default;
		$port = isset($payload['port']) ? (int) $payload['port'] : 9100;
		$feedLines = isset($payload['feed_lines']) ? (int) $payload['feed_lines'] : 3;
		$shouldCut = isset($payload['cut']) ? (bool) $payload['cut'] : true;

		if ($feedLines < 0) {
			$feedLines = 0;
		}

		if ($connectorType !== 'dummy' && $printerTarget === '') {
			return $this->respond(422, array(
				'success' => false,
				'message' => 'printer_target is required for non-dummy connector.'
			));
		}

		try {
			switch ($connectorType) {
				case 'windows':
					$connector = new \Mike42\Escpos\PrintConnectors\WindowsPrintConnector($printerTarget);
					break;

				case 'file':
					$connector = new \Mike42\Escpos\PrintConnectors\FilePrintConnector($printerTarget);
					break;

				case 'network':
					$connector = new \Mike42\Escpos\PrintConnectors\NetworkPrintConnector($printerTarget, $port);
					break;

				case 'dummy':
					$connector = new \Mike42\Escpos\PrintConnectors\DummyPrintConnector();
					break;

				default:
					return $this->respond(422, array(
						'success' => false,
						'message' => 'Unsupported connector_type. Use windows, file, network, or dummy.'
					));
			}

			$printer = new \Mike42\Escpos\Printer($connector);
			try {
				$this->printRestaurantInvoiceLayout($printer, $invoice, $feedLines, $shouldCut);
			} finally {
				try {
					$printer->close();
				} catch (Exception $closeEx) {
					// Keep original exception context.
				}
			}

			return $this->respond(200, array(
				'success' => true,
				'message' => 'Restaurant invoice example printed successfully.',
				'source' => 'restaurant_example_data.json',
				'connector_type' => $connectorType,
				'printer_target' => $printerTarget,
				'port' => $connectorType === 'network' ? $port : null
			));
		} catch (Exception $e) {
			return $this->respond(500, array(
				'success' => false,
				'message' => 'Print failed: ' . $e->getMessage()
			));
		}
	}

	private function printRestaurantInvoiceLayout($printer, $invoice, $feedLines, $shouldCut)
	{
		$maxChars = (int) $this->maxCharSet(1);
		$restaurantName = isset($invoice['restaurant']['name']) ? strtoupper(trim((string) $invoice['restaurant']['name'])) : 'RESTAURANT';
		$restaurantPhone = isset($invoice['restaurant']['phone']) ? trim((string) $invoice['restaurant']['phone']) : '';
		$invoiceNumber = isset($invoice['invoice_number']) ? (string) $invoice['invoice_number'] : '-';
		$openTime = isset($invoice['cashier']['open_time']) ? (string) $invoice['cashier']['open_time'] : '-';
		$cashierName = isset($invoice['cashier']['name']) ? (string) $invoice['cashier']['name'] : '-';
		$diTempat = isset($invoice['cashier']['dine_in']) ? (string) $invoice['cashier']['dine_in'] : '1';
		$payment_status = isset($invoice['payment_status']) ? strtoupper((string) $invoice['payment_status']) : '-';
		// $paymentMethod = isset($invoice['payment_method']) ? (string) $invoice['payment_method'] : '-';

		$items = isset($invoice['items']) && is_array($invoice['items']) ? $invoice['items'] : array();

		$printer->initialize();
		$printer->setTextSize(1, 1);
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->text($restaurantName . "\n");
		$printer->text($restaurantPhone . "\n");

		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text($invoiceNumber."\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text($payment_status."\n");		
		$printer->text(str_repeat('-', $maxChars) . "\n");

		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_LEFT);
		$printer->text($this->justifyRow('Open Time :', $openTime, $maxChars, ' ') . "\n");
		$printer->text($this->justifyRow('User :', $cashierName, $maxChars, ' ') . "\n");
		$printer->text($this->justifyRow('Di Tempat :', $diTempat, $maxChars, ' ') . "\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");

		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}

			$name = isset($item['name']) ? trim((string) $item['name']) : '-';
			$qty = isset($item['qty']) ? (float) $item['qty'] : 0;
			$price = isset($item['price']) ? (float) $item['price'] : 0;
			$subtotal_row = $qty * $price;
			
			$printer->setEmphasis(true);
			$printer->text($name . "\n");
			$printer->setEmphasis(false);
			$qty_label = " ".$qty . " x " . $this->formatRupiah($price);
			$printer->text($this->justifyRow($qty_label, $this->formatRupiah($subtotal_row), $maxChars, ' '));
			$printer->feed();
		}

		$subtotal = isset($invoice['subtotal']) ? (float) $invoice['subtotal'] : 0;
		$pb1 = isset($invoice['pb1']) ? (float) $invoice['pb1'] : 0;
		$service = isset($invoice['service']) ? (float) $invoice['service'] : 0;
		$total = isset($invoice['total']) ? (float) $invoice['total'] : ($subtotal + $pb1 + $service);
		$printedTime = isset($invoice['printed_time']) ? (string) $invoice['printed_time'] : date('Y-m-d H:i');

		$printer->text(str_repeat('-', $maxChars) . "\n");
		$printer->text($this->justifyRow('Subtotal', $this->formatRupiah($subtotal), $maxChars, ' ') . "\n");
		$printer->text($this->justifyRow('PB1', $this->formatRupiah($pb1), $maxChars, ' ') . "\n");
		$printer->text($this->justifyRow('Service', $this->formatRupiah($service), $maxChars, ' ') . "\n");
		$printer->text(str_repeat('-', $maxChars) . "\n");

		$printer->setTextSize(1,2);
		$printer->setEmphasis(true);
		$printer->text($this->justifyRow('TOTAL', $this->formatRupiah($total), $maxChars, ' ') . "\n");
		$printer->setEmphasis(false);		
		$printer->setTextSize(1,1);
		$printer->text(str_repeat('-', $maxChars) . "\n");
		
		$printer->setJustification(\Mike42\Escpos\Printer::JUSTIFY_CENTER);
		$printer->text($printedTime . "\n");

		$printer->feed($feedLines > 0 ? $feedLines : 2);
		if ($shouldCut) {
			$printer->cut();
		}
	}

	private function formatRupiah($amount)
	{
		return number_format((float) $amount, 0, ',', '.');
	}

}
