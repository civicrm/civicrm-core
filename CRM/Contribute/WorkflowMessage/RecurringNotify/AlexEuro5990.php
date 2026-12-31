<?php

class CRM_Contribute_WorkflowMessage_RecurringNotify_AlexEuro5990 extends \Civi\WorkflowMessage\WorkflowMessageExample {

  public function getExamples(): iterable {
    yield [
      'name' => "workflow/{$this->wfName}/{$this->exName}/start",
      'title' => ts('Recurring Notification: Alex, Started'),
      'tags' => ['preview'],
    ];
    yield [
      'name' => "workflow/{$this->wfName}/{$this->exName}/end",
      'title' => ts('Recurring Notification: Alex, Ended'),
      'tags' => ['preview'],
    ];
  }

  public function build(array &$example): void {
    $isStart = basename($example['name']) === 'start';
    $msg = (new CRM_Contribute_WorkflowMessage_RecurringNotify())
      ->setContact(\Civi\Test::example('entity/Contact/Alex'))
      ->setContributionRecur(\Civi\Test::example('entity/ContributionRecur/Euro5990/pending'))
      ->setRecurTxnType($isStart ? CRM_Contribute_WorkflowMessage_RecurringNotify::START : CRM_Contribute_WorkflowMessage_RecurringNotify::END)
      ->setAutoRenewMembership(FALSE);
    $example['data'] = $this->toArray($msg);
  }

}
