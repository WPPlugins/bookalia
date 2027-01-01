<?php
declare(strict_types = 1);

namespace Bookalia\Vendor\BaconQrCode\Renderer;

use Bookalia\Vendor\BaconQrCode\Encoder\QrCode;

interface RendererInterface
{
    public function render(QrCode $qrCode) : string;
}
