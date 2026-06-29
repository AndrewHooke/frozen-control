<?php
// /frozen/public/img/skin_head.php?nick=Nick
// Рендер головы (8x8) + слой шапки (hat), масштаб 10x
$nick = $_GET['nick'] ?? '';
$nick = preg_replace('/[^a-zA-Z0-9_]/', '', $nick);
if ($nick === '') { http_response_code(400); exit; }

$cacheDir = __DIR__ . '/_cache';
$renderDir = __DIR__ . '/_cache_head';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
if (!is_dir($renderDir)) @mkdir($renderDir, 0775, true);

$skinFile = "{$cacheDir}/{$nick}.png";
$renderFile = "{$renderDir}/{$nick}.png";
$ttl = 6 * 3600;

if (file_exists($renderFile) && (time() - filemtime($renderFile)) <= $ttl) {
  header('Content-Type: image/png'); readfile($renderFile); exit;
}

if (!file_exists($skinFile) || (time() - filemtime($skinFile)) > $ttl) {
  $url = "https://skins.mcskill.net/MinecraftSkins/{$nick}.png";
  $png = @file_get_contents($url);
  if ($png === false) { http_response_code(404); exit; }
  file_put_contents($skinFile, $png);
}

$skin = @imagecreatefrompng($skinFile);
if (!$skin) { http_response_code(500); exit; }
imagealphablending($skin, true);
imagesavealpha($skin, true);

$head = imagecreatetruecolor(8, 8);
imagesavealpha($head, true);
$transparent = imagecolorallocatealpha($head, 0,0,0,127);
imagefill($head, 0,0, $transparent);
imagealphablending($head, true);

// head base (8,8) size 8x8; hat (40,8)
imagecopy($head, $skin, 0,0, 8,8, 8,8);
imagecopy($head, $skin, 0,0, 40,8, 8,8);

$scale = 10;
$out = imagecreatetruecolor(8*$scale, 8*$scale);
imagesavealpha($out, true);
imagefill($out, 0,0, $transparent);
imagealphablending($out, false);
imagecopyresampled($out, $head, 0,0, 0,0, 8*$scale,8*$scale, 8,8);

imagepng($out, $renderFile);
header('Content-Type: image/png');
readfile($renderFile);

imagedestroy($out);
imagedestroy($head);
imagedestroy($skin);
