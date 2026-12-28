<?php
namespace Civi\CiUtil;

/**
 * Class ComparisonPrinter
 *
 * @package Civi\CiUtil
 */
class ComparisonPrinter {
  public $headers;
  public $hasHeader = FALSE;

  public function __construct($headers) {
    $this->headers = $headers;
  }

  public function printHeader() {
    if ($this->hasHeader) {
      return;
    }

    ## LEGEND
    print "LEGEND\n";
    $i = 1;
    foreach ($this->headers as $header) {
      printf("% 2d: %s\n", $i, $header);
      $i++;
    }
    print "\n";

    ## HEADER
    printf("%-90s ", 'TEST NAME');
    $i = 1;
    foreach ($this->headers as $header) {
      printf("%-10d ", $i);
      $i++;
    }
    print "\n";

    $this->hasHeader = TRUE;
  }

  /**
   * @param string $test
   * @param string[] $values
   */
  public function printRow(string $test, array $values): void {
    $this->printHeader();
    printf("%-90s ", $test);
    foreach ($values as $value) {
      printf("%-10s ", $value);
    }
    print "\n";
  }

}
