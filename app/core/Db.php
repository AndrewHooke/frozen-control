<?php
namespace App\Core;

class Db {
  public static function pdo(array $config): \PDO {
    $dsn = $config['db']['dsn'];
    $user = $config['db']['user'];
    $pass = $config['db']['pass'];

	    // MYSQL_ATTR_INIT_COMMAND доступен только при подключённом драйвере pdo_mysql.
	    // На некоторых хостингах/окружениях (или при использовании другого драйвера)
	    // эта константа отсутствует и приводит к фаталу (HTTP 500).
	    $opts = [
	      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
	      \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
	    ];
	    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
	      $opts[\PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4";
	    }

	    $pdo = new \PDO($dsn, $user, $pass, $opts);
    return $pdo;
  }

  /**
   * Создать PDO из секции вида ['dsn'=>..., 'user'=>..., 'pass'=>...]
   */
  public static function pdoFrom(array $dbSection): \PDO {
    $dsn = $dbSection['dsn'] ?? '';
    $user = $dbSection['user'] ?? '';
    $pass = $dbSection['pass'] ?? '';
    if ($dsn === '') {
      throw new \RuntimeException('Missing DSN');
    }

	    $opts = [
	      \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
	      \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
	    ];
	    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
	      $opts[\PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4";
	    }
	    return new \PDO($dsn, $user, $pass, $opts);
  }
}
