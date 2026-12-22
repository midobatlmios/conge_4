<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as Generator;
use chillerlan\QRCode\QROptions;

/** QR codes for the PDFs, as an image to put in an <img src>. */
class QrCode
{
    /** A PNG data URI: dompdf prints it as is, without fetching anything. */
    public static function dataUri(string $text): string
    {
        return (new Generator(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            // Still readable with ~15 % of it damaged (stamp, fold, photocopy).
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'outputBase64' => true,
        ])))->render($text);
    }
}
