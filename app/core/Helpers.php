<?php
namespace App\Core;

class Helpers {
  public static function e(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }
  public static function nick(string $s): string {
    return preg_replace('/[^a-zA-Z0-9_]/', '', $s);
  }
  public static function redirect(string $path): never {
    header("Location: " . BASE_PATH . $path);
    exit;
  }
  public static function now(): string {
    return date('Y-m-d H:i:s');
  }
  public static function token(int $len = 32): string {
    return bin2hex(random_bytes($len/2));
  }
}
