<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class QrCode
{
    /** An <svg> element, to put straight into a page. */
    public static function svg(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 2), new SvgImageBackEnd)))->writeString($text);

        return substr($svg, (int) strpos($svg, '<svg'));
    }
}
