<?php
// /frozen/public/img/skin.php?nick=SomeNick
$nick = $_GET['nick'] ?? '';
$nick = preg_replace('/[^a-zA-Z0-9_]/', '', $nick);
if ($nick === '') { http_response_code(400); exit; }

$cacheDir = __DIR__ . '/_cache';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);

$cacheFile = "{$cacheDir}/{$nick}.png";
$ttl = 6 * 3600;

if (!file_exists($cacheFile) || (time() - filemtime($cacheFile)) > $ttl) {
  $url = "https://skins.mcskill.net/MinecraftSkins/{$nick}.png";
  $png = @file_get_contents($url);
  if ($png === false) { http_response_code(404); exit; }
  file_put_contents($cacheFile, $png);
}

$skin = @imagecreatefrompng($cacheFile);
if (!$skin) { http_response_code(500); exit; }

// Face (8x8) at (8,8). Optionally overlay hat (8x8) at (40,8) if exists.
$out = imagecreatetruecolor(128, 128);
imagesavealpha($out, true);
$transparent = imagecolorallocatealpha($out, 0,0,0,127);
imagefill($out, 0,0, $transparent);

imagecopyresampled($out, $skin, 0,0, 8,8, 128,128, 8,8);

// Hat overlay (layer) – on many skins it is used
$hat = imagecreatetruecolor(128, 128);
imagesavealpha($hat, true);
imagefill($hat, 0,0, $transparent);
imagecopyresampled($hat, $skin, 0,0, 40,8, 128,128, 8,8);
imagecopy($out, $hat, 0,0, 0,0, 128,128);

header('Content-Type: image/png');
imagepng($out);

imagedestroy($hat);
imagedestroy($out);
imagedestroy($skin);
