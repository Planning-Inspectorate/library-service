<?php

namespace Drupal\pins_search_azure\Plugin\search_api\backend;

use Drupal\search_api\IndexInterface;
use Drupal\search_api\SearchApiException;
use Drupal\search_api_aais\Plugin\search_api\backend\SearchApiAzureAiSearchBackend;

/**
 * Cleans up indexing token usage when an Azure index is cleared.
 */
class PinsAzureSearchBackend extends SearchApiAzureAiSearchBackend {

  /**
   * {@inheritdoc}
   */
  public function deleteAllIndexItems(IndexInterface $index, $datasource_id = NULL): void {
    if ($index->isReadOnly()) {
      return;
    }

    parent::deleteAllIndexItems($index, $datasource_id);

    try {
      \Drupal::service('pins_search_azure.token_usage_tracker')
        ->deleteForIndex($index->id());
    }
    catch (\Exception $e) {
      throw new SearchApiException(
        sprintf(
          'Azure index "%s" was cleared, but its indexing token usage could not be deleted: %s',
          $index->id(),
          $e->getMessage()
        ),
        0,
        $e
      );
    }
  }

}
