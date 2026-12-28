<?php
namespace Civi\CiUtil;

/**
 * Class Arrays
 *
 * @package Civi\CiUtil
 */
class Arrays {

  /**
   * @param array[] $arr
   * @param int|string $col
   */
  public static function collect(array $arr, $col): array {
    $r = [];
    foreach ($arr as $k => $item) {
      $r[$k] = $item[$col];
    }
    return $r;
  }

}
