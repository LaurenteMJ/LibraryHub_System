<?php

require_once __DIR__ . '/bootstrap.php';

if (!extension_loaded('gd')) {
    http_response_code(503);
    exit;
}

$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
$answer = '';
for ($i = 0; $i < 5; $i++) {
    $answer .= $alphabet[random_int(0, strlen($alphabet) - 1)];
}
$_SESSION['captcha_answer'] = strtolower($answer);

$image = imagecreatetruecolor(280, 76);
$background = imagecolorallocate($image, 250, 252, 255);
$ink = imagecolorallocate($image, 18, 49, 77);
imagefill($image, 0, 0, $background);

$fontPath = 'C:\\Windows\\Fonts\\arialbd.ttf';
if (function_exists('imagettftext') && is_file($fontPath)) {
    $fontSize = 39;
    $bounds = imagettfbbox($fontSize, 0, $fontPath, $answer);
    $textWidth = $bounds[2] - $bounds[0];
    $x = (int) ((imagesx($image) - $textWidth) / 2);
    imagettftext($image, $fontSize, 0, $x, 56, $ink, $fontPath, $answer);
} else {
    $text = imagecreatetruecolor(140, 38);
    $textBackground = imagecolorallocate($text, 250, 252, 255);
    $textInk = imagecolorallocate($text, 18, 49, 77);
    imagefill($text, 0, 0, $textBackground);
    imagestring($text, 5, 37, 14, $answer, $textInk);
    imagecopyresized($image, $text, 0, 0, 0, 0, 280, 76, 140, 38);
    imagedestroy($text);
}

header('Content-Type: image/png');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
imagepng($image);
imagedestroy($image);
