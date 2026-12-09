<?php

namespace Drupal\pins_search_azure\Form;

use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\pins_search_azure\Services\TokenUsageTracker;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\pins_search_azure\Services\TokenUsageSummary;

/**
 * Displays indexing token usage with confirmed bulk deletion.
 */
class TokenUsageReportForm extends FormBase {

  protected Connection $database;

  protected TokenUsageTracker $tracker;

  public function __construct(Connection $database, TokenUsageTracker $tracker) {
    $this->database = $database;
    $this->tracker = $tracker;
  }

  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('database'),
      $container->get('pins_search_azure.token_usage_tracker')
    );
  }

  public function getFormId() {
    return 'pins_search_azure_token_usage_report';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#cache']['max-age'] = 0;

    $selected_ids = $form_state->get('selected_ids');
    if ($selected_ids) {
      $form['confirmation'] = [
        '#markup' => $this->formatPlural(
          count($selected_ids),
          'Delete the selected indexing token-usage record?',
          'Delete the @count selected indexing token-usage records?'
        ),
        '#prefix' => '<p>',
        '#suffix' => '</p>',
      ];
      $form['description'] = [
        '#markup' => $this->t('This cannot be undone. Azure indexed content and live-search usage will not be deleted.'),
        '#prefix' => '<p>',
        '#suffix' => '</p>',
      ];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Confirm deletion'),
        '#button_type' => 'primary',
      ];
      $form['actions']['cancel'] = [
        '#type' => 'link',
        '#title' => $this->t('Cancel'),
        '#url' => Url::fromRoute('pins_search_azure.token_usage_report'),
      ];
      return $form;
    }

    $totals_query = $this->database->select('pins_search_azure_token_usage', 't');
    $totals_query->addExpression('SUM(t.prompt_tokens)', 'prompt_sum');
    $totals_query->addExpression('SUM(t.total_tokens)', 'total_sum');
    $totals_query->addExpression('COUNT(*)', 'row_count');
    $totals = $totals_query->execute()->fetchAssoc();

    $form['summary'] = [
      '#markup' => $this->t('Total prompt tokens: @prompt / Total tokens: @total across @count items.', [
        '@prompt' => (int) ($totals['prompt_sum'] ?? 0),
        '@total' => (int) ($totals['total_sum'] ?? 0),
        '@count' => (int) ($totals['row_count'] ?? 0),
      ]),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];

    $form['averages'] = TokenUsageSummary::build(
      (int) ($totals['total_sum'] ?? 0),
      (int) ($totals['row_count'] ?? 0)
    );

    $header = [
      'index' => ['data' => $this->t('Index'), 'field' => 't.index_id'],
      'item' => ['data' => $this->t('Item'), 'field' => 't.item_id'],
      'fields' => ['data' => $this->t('Field count'), 'field' => 't.field_count'],
      'prompt' => ['data' => $this->t('Prompt tokens'), 'field' => 't.prompt_tokens'],
      'total' => ['data' => $this->t('Total tokens'), 'field' => 't.total_tokens'],
      'recorded' => ['data' => $this->t('Recorded'), 'field' => 't.created', 'sort' => 'desc'],
    ];

    $query = $this->database->select('pins_search_azure_token_usage', 't')
      ->extend('Drupal\Core\Database\Query\TableSortExtender')
      ->extend('Drupal\Core\Database\Query\PagerSelectExtender');
    $query->fields('t', [
      'id',
      'index_id',
      'item_id',
      'field_count',
      'prompt_tokens',
      'total_tokens',
      'created',
    ]);
    $query->orderByHeader($header);
    $query->orderBy('t.id', 'DESC');
    $query->limit(50);

    $options = [];
    $date_formatter = \Drupal::service('date.formatter');
    foreach ($query->execute() as $record) {
      $options[$record->id] = [
        'index' => ['data' => ['#plain_text' => $record->index_id]],
        'item' => ['data' => ['#plain_text' => $record->item_id]],
        'fields' => $record->field_count,
        'prompt' => $record->prompt_tokens,
        'total' => $record->total_tokens,
        'recorded' => $date_formatter->format($record->created, 'short'),
      ];
    }

    $form['records'] = [
      '#type' => 'tableselect',
      '#header' => $header,
      '#options' => $options,
      '#empty' => $this->t('No indexing token usage has been recorded yet.'),
    ];
    $form['pager'] = ['#type' => 'pager'];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Delete selected'),
      '#disabled' => !$options,
    ];
    $form['help'] = [
      '#markup' => $this->t('Select all selects only the records on this page. Deleting usage records does not delete Azure indexed content.'),
      '#prefix' => '<p>',
      '#suffix' => '</p>',
    ];

    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state) {
    if (!$form_state->get('selected_ids')
      && !array_filter($form_state->getValue('records', []))) {
      $form_state->setErrorByName('records', $this->t('Select at least one record to delete.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $selected_ids = $form_state->get('selected_ids');
    if (!$selected_ids) {
      $selected_ids = array_map(
        'intval',
        array_values(array_filter($form_state->getValue('records', [])))
      );
      $form_state->set('selected_ids', $selected_ids);
      $form_state->setRebuild();
      return;
    }

    $deleted = $this->tracker->deleteRecords($selected_ids);
    if ($deleted === 0) {
      $this->messenger()->addWarning($this->t('No records were deleted. The selected records may already have been removed.'));
    }
    else {
      $this->messenger()->addStatus($this->formatPlural(
        $deleted,
        'Deleted 1 indexing token-usage record.',
        'Deleted @count indexing token-usage records.'
      ));
    }

    $form_state->setRedirect('pins_search_azure.token_usage_report');
  }

}
