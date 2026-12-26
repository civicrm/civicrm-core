<?php
namespace Civi\CiUtil;

/**
 * Class Arrays
 *
 * @package Civi\CiUtil
 */
class Arrays {

  /**
   * @return array
   */
  public static function collect($arr, $col) {
    $r = [];
    foreach ($arr as $k => $item) {
      $r[$k] = $item[$col];
    }
    return $r;
  }

}
