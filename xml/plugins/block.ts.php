<?php

/**
 * @param array $params
 *
 * @return string
 */
function smarty_block_ts($params, $text, &$smarty) {
  return ts($text, $params);
}
