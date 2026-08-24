<?php

namespace Civi\Api4\Action\SearchDisplay;

/**
 * Download the results of a SearchDisplay as a spreadsheet.
 *
 * Note: unlike other APIs this action will directly output a file
 * if 'format' is set to anything other than 'array'.
 *
 * @method $this setFormat(string $format)
 * @method string getFormat()
 * @method $this setRowKeys(array $rowKeys)
 * @method array|null getRowKeys()
 * @package Civi\Api4\Action\SearchDisplay
 */
class Download extends AbstractRunAction {
  use ResultDataTrait;

  /**
   * Optional list of row keys to filter the downloaded rows
   * @var array
   */
  protected $rowKeys;

  /**
   * @param \Civi\Api4\Result\SearchDisplayRunResult $result
   * @throws \CRM_Core_Exception
   */
  protected function processResult(\Civi\Api4\Result\SearchDisplayRunResult $result) {
    $entityName = $this->savedSearch['api_entity'];
    $apiParams =& $this->_apiParams;
    $settings =& $this->display['settings'];
    $fileName = '';

    $this->filterPrintableColumns($settings);
    $this->preprocessLinks();

    // Displays are only exportable if they have actions enabled
    if (empty($settings['actions'])) {
      \CRM_Utils_System::permissionDenied();
    }

    // Force limit if the display has no pager
    if (!isset($settings['pager']) && !empty($settings['limit'])) {
      $apiParams['limit'] = $settings['limit'];
    }
    $apiParams['orderBy'] = $this->getOrderByFromSort();
    $this->augmentSelectClause();

    $this->applyFilters();
    $this->applyRowKeysFilter();

    if ($this->missingRequiredFilters) {
      throw new \CRM_Core_Exception(ts('Cannot download results: required filter(s) not supplied: %1', [
        1 => implode(', ', $this->missingRequiredFilters),
      ]));
    }

    $apiResult = civicrm_api4($entityName, 'get', $apiParams);

    $rows = $this->formatResult($apiResult);

    if ('array' === $this->format) {
      $result->exchangeArray($this->processData($this->display['label'], $this->display['settings']['columns'], $rows, $fileName));
      return;
    }
    else {
      $this->processData($this->display['label'], $this->display['settings']['columns'], $rows, $fileName);
    }
    $bypass_headers = ['array'];
    if (!in_array($this->format, $bypass_headers)) {
      $this->sendHeaders($fileName);
    }
    \CRM_Utils_System::civiExit();
  }

  /**
   * Filter query to specific selected row keys if provided.
   */
  private function applyRowKeysFilter(): void {
    if (empty($this->rowKeys)) {
      return;
    }
    $keyFields = array_values($this->getRowKeyFields());
    if (count($keyFields) === 1) {
      $this->_apiParams['where'][] = [$keyFields[0], 'IN', $this->rowKeys];
    }
    elseif (count($keyFields) > 1) {
      $orClauses = [];
      foreach ($this->rowKeys as $rowKey) {
        $keyParts = explode(',', (string) $rowKey);
        $andClauses = [];
        foreach ($keyFields as $idx => $field) {
          $val = $keyParts[$idx] ?? '';
          $andClauses[] = $val === '' ? [$field, 'IS NULL'] : [$field, '=', $val];
        }
        $orClauses[] = ['AND', $andClauses];
      }
      if ($orClauses) {
        $this->_apiParams['where'][] = ['OR', $orClauses];
      }
    }
  }

  /**
   * Return raw value if it is a single date, otherwise return parent
   * {@inheritDoc}
   */
  protected function formatViewValue($key, $rawValue, $data, $dataType, $format = NULL) {
    if (is_array($rawValue)) {
      return parent::formatViewValue($key, $rawValue, $data, $dataType, $format);
    }

    if (($dataType === 'Date' || $dataType === 'Timestamp') && in_array($this->format, ['csv', 'xlsx', 'ods'])) {
      return $rawValue;
    }

    if ($dataType === 'Money') {
      if (in_array($this->format, ['array', 'csv'], TRUE) || $format === 'number') {
        return $rawValue;
      }
      $currencyField = $this->getCurrencyField($key);
      $currency = is_string($data[$currencyField] ?? NULL) ? $data[$currencyField] : \Civi::settings()->get('defaultCurrency');

      return [
        'currency' => $currency,
        'value' => $rawValue,
      ];
    }

    if (in_array($this->format, ['array', 'csv'], TRUE)) {
      return parent::formatViewValue($key, $rawValue, $data, $dataType, $format);
    }

    return $rawValue;
  }

  /**
   * Sets headers based on content type and file name
   *
   * @param string $fileName
   */
  protected function sendHeaders(string $fileName) {
    if (headers_sent()) {
      return;
    }
    header('Content-Type: ' . $this->formats[$this->format]['mime']);
    header('Content-Transfer-Encoding: binary');
    header('Content-Description: File Transfer');
    header('Content-Disposition: ' . $this->getContentDisposition($fileName));
  }

  /**
   * Copied from \League\Csv\AbstractCsv::sendHeaders()
   * @param string $fileName
   * @return string
   */
  protected function getContentDisposition(string $fileName) {
    $flag = FILTER_FLAG_STRIP_LOW;
    if (strlen($fileName) !== mb_strlen($fileName)) {
      $flag |= FILTER_FLAG_STRIP_HIGH;
    }

    /** @var string $filtered_name */
    $filtered_name = filter_var($fileName, FILTER_UNSAFE_RAW, $flag);
    $filenameFallback = str_replace('%', '', $filtered_name);

    $disposition = sprintf('attachment; filename="%s"', str_replace('"', '\\"', $filenameFallback));
    if ($fileName !== $filenameFallback) {
      $disposition .= sprintf("; filename*=utf-8''%s", rawurlencode($fileName));
    }
    return $disposition;
  }

}
