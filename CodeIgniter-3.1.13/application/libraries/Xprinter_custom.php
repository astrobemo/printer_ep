<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Xprinter_custom extends \Mike42\Escpos\Printer
{
	public function __construct($connector)
	{
		parent::__construct($connector);
	}

	public function forceQrCode($content, $size = 8)
	{
		$this->qrCode($content, self::QR_ECLEVEL_L, $size, self::QR_MODEL_2);
	}
}
