<?php

namespace Drupal\pins_search_azure\Services;

/**
 * Builds average token usage and estimated cost for a report.
 */
class TokenUsageSummary {

  /**
   * Builds the average metrics from the report's existing totals.
   */
  public static function build(int $total_tokens, int $row_count): array {
    $cost = $_ENV['AI_TOKEN_COST'] ?? getenv('AI_TOKEN_COST');
    $cost_configured = $cost !== FALSE && trim((string) $cost) !== '';
    $cost_valid = $cost_configured
      && is_numeric($cost)
      && is_finite((float) $cost)
      && (float) $cost >= 0;

    if ($cost_configured && !$cost_valid) {
      \Drupal::logger('pins_search_azure')->warning(
        'AI_TOKEN_COST must be a non-negative number.'
      );
    }

    $average = $row_count > 0 ? $total_tokens / $row_count : NULL;

    $build['average_tokens'] = [
      '#markup' => t('Average Tokens: @average', [
        '@average' => $average === NULL ? t('Not available') : number_format($average, 2),
      ]),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];

    if (!$cost_configured || !$cost_valid) {
      $formatted_cost = t('Not configured');
    }
    elseif ($average === NULL) {
      $formatted_cost = t('Not available');
    }
    else {
      $formatted_cost = '£' . number_format($average * (float) $cost, 6);
    }

    $build['average_cost'] = [
      '#markup' => t('Average Cost: @cost', ['@cost' => $formatted_cost]),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];

    return $build;
  }

}
