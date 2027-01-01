<?php
use CRM_ChartKit_ExtensionUtil as E;

/**
 * Collection of upgrade steps.
 */
class CRM_ChartKit_Upgrader extends CRM_Extension_Upgrader_Base {

  /**
   * Upgrade 1000 - move existing integer x-axis charts to the new 'band' scale type.
   *
   * The 'integer' x-axis scale type used to render as a d3 band scale for every
   * chart type. It now renders as a linear scale (so the first and last values
   * reach the axis ends), and a separate 'band' scale type carries the old banded
   * behaviour. Convert every existing chart-kit display whose x column is
   * 'integer' to 'band' so it keeps rendering exactly as it did before the split;
   * new displays pick the scale type that suits their chart.
   *
   * @return bool
   */
  public function upgrade_1000(): bool {
    $this->ctx->log->info('Applying update 1000 - move existing integer x-axis charts to the band scale.');
    $displays = \Civi\Api4\SearchDisplay::get(FALSE)
      ->addWhere('type', '=', 'chart-kit')
      ->execute();
    foreach ($displays as $display) {
      $settings = $display['settings'] ?? [];
      if (empty($settings['columns'])) {
        continue;
      }
      $changed = FALSE;
      foreach ($settings['columns'] as $index => $column) {
        if (($column['axis'] ?? NULL) === 'x' && ($column['scaleType'] ?? NULL) === 'integer') {
          $settings['columns'][$index]['scaleType'] = 'band';
          $changed = TRUE;
        }
      }
      if ($changed) {
        \Civi\Api4\SearchDisplay::update(FALSE)
          ->addWhere('id', '=', $display['id'])
          ->addValue('settings', $settings)
          ->execute();
      }
    }
    return TRUE;
  }

}
