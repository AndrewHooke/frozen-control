<?php
$nick = $_GET['nick'] ?? '';
$nick = preg_replace('/[^a-zA-Z0-9_]/', '', $nick);
if ($nick === '') { http_response_code(400); exit; }

$cacheDir = __DIR__ . '/_cache';
$renderDir = __DIR__ . '/_cache_render';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0775, true);
if (!is_dir($renderDir)) @mkdir($renderDir, 0775, true);

$skinFile = "{$cacheDir}/{$nick}.png";
$renderFile = "{$renderDir}/{$nick}.png";
$ttl = 6 * 3600;

if (file_exists($renderFile) && (time() - filemtime($renderFile)) <= $ttl) {
  header('Content-Type: image/png');
  readfile($renderFile);
  exit;
}

if (!file_exists($skinFile) || (time() - filemtime($skinFile)) > $ttl) {
  $url = "https://skins.mcskill.net/MinecraftSkins/{$nick}.png";
  $png = @file_get_contents($url);
  if ($png === false) { http_response_code(404); exit; }
  file_put_contents($skinFile, $png);
}

$skin = @imagecreatefrompng($skinFile);
if (!$skin) { http_response_code(500); exit; }

$w = imagesx($skin);
$h = imagesy($skin);
$is64 = ($w >= 64 && $h >= 64);

imagealphablending($skin, true);
imagesavealpha($skin, true);

$baseW = 16; $baseH = 32;
$paper = imagecreatetruecolor($baseW, $baseH);
imagesavealpha($paper, true);
$transparent = imagecolorallocatealpha($paper, 0,0,0,127);
imagefill($paper, 0,0, $transparent);
imagealphablending($paper, true);

function blit($dst, $src, $dx, $dy, $sx, $sy, $sw, $sh) {
  imagecopy($dst, $src, $dx, $dy, $sx, $sy, $sw, $sh);
}

// Head + hat
blit($paper,$skin, 4,0, 8,8, 8,8);
blit($paper,$skin, 4,0, 40,8, 8,8);

// Body + jacket
blit($paper,$skin, 4,8, 20,20, 8,12);
blit($paper,$skin, 4,8, 20,36, 8,12);

// Right arm + sleeve
blit($paper,$skin, 0,8, 44,20, 4,12);
blit($paper,$skin, 0,8, 44,36, 4,12);

// Left arm (64x64) or mirror
if ($is64) {
  blit($paper,$skin, 12,8, 36,52, 4,12);
  blit($paper,$skin, 12,8, 52,52, 4,12);
} else {
  blit($paper,$skin, 12,8, 44,20, 4,12);
  blit($paper,$skin, 12,8, 44,36, 4,12);
}

// Right leg + pants
blit($paper,$skin, 4,20, 4,20, 4,12);
blit($paper,$skin, 4,20, 4,36, 4,12);

// Left leg (64x64) or mirror
if ($is64) {
  blit($paper,$skin, 8,20, 20,52, 4,12);
  blit($paper,$skin, 8,20, 4,52, 4,12);
} else {
  blit($paper,$skin, 8,20, 4,20, 4,12);
  blit($paper,$skin, 8,20, 4,36, 4,12);
}

$scale = 16; // 256x512 (крупнее) // 224x448
$outW = $baseW * $scale;
$outH = $baseH * $scale;

$out = imagecreatetruecolor($outW, $outH);
imagesavealpha($out, true);
imagefill($out, 0,0, $transparent);
imagealphablending($out, false);
imagecopyresampled($out, $paper, 0,0, 0,0, $outW,$outH, $baseW,$baseH);

imagepng($out, $renderFile);

header('Content-Type: image/png');
readfile($renderFile);

imagedestroy($out);
imagedestroy($paper);
imagedestroy($skin);
