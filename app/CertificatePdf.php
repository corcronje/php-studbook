<?php
require_once dirname(__FILE__) . '/../vendor/tcpdf/tcpdf.php';

class CertificatePdf extends TCPDF
{
    public function __construct()
    {
        require dirname(__FILE__) . '/../vendor/tcpdf/config/lang/eng.php';
        // TCPDF 3 reads the language direction during construction.
        $this->l = $l;
        parent::__construct();
    }

    public function Error($message)
    {
        throw new Exception('PDF error: ' . $message);
    }
}
