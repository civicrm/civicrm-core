<?php

/**
 * Define the security-constraints to apply to user-supplied Smarty content.
 *
 * This policy is mapped into Smarty's security implementation.
 */
class CRM_Core_Smarty_UserContentPolicy extends \Civi\Core\Service\AutoService {

  /**
   * This is an array of disabled tags.
   * If empty no restriction by disabled_tags.
   *
   * @var array
   */
  public $disabled_tags = ['crmAPI'];

  public $allow_constants = FALSE;

  public $allow_super_globals = FALSE;

  /**
   * @service civi.smarty.userContent
   */
  public static function create(): CRM_Core_Smarty_UserContentPolicy {
    $instance = new CRM_Core_Smarty_UserContentPolicy();

    $event = \Civi\Core\Event\GenericHookEvent::create(['policy' => $instance]);
    Civi::dispatcher()->dispatch('hook_civicrm_userContentPolicy', $event);

    return $instance;
  }

  public function enable(): void {
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->enableSecurity($this->createSmartyPolicy());
  }

  public function disable(): void {
    $smarty = CRM_Core_Smarty::singleton();
    $smarty->disableSecurity();
  }

  protected function createSmartyPolicy(): string {
    $obj = new class(NULL) extends \Smarty\Security {

      public function __construct($smarty) {
        if ($smarty !== NULL) {
          parent::__construct($smarty);
        }

        /** @var \CRM_Core_Smarty_UserContentPolicy $policy */
        $policy = Civi::service('civi.smarty.userContent');

        $this->static_classes = NULL;
        $this->allow_constants = $policy->allow_constants;
        $this->allow_super_globals = $policy->allow_super_globals;
      }

    };
    return get_class($obj);
  }

  /**
   * Check access to tags that are not covered by Smarty's security policy.
   *
   * @param string $tag
   * @param \Smarty|\CRM_Core_Smarty $smarty
   * @return void
   * @throws \Exception
   */
  public static function assertTagAllowed(string $tag, $smarty = NULL): void {
    if (!\Civi\Core\Container::isContainerBooted()) {
      // We don't run user content before the system has booted.
      // So the details here are kind of academic.
      // Main thing: don't force a premature bootstrap.
      $disabledTags = ['crmAPI'];
    }
    else {
      $smarty ??= CRM_Core_Smarty::singleton();
      if (!$smarty->security_policy) {
        return;
      }

      $policy = Civi::service('civi.smarty.userContent');
      $disabledTags = $policy->disabled_tags;
    }

    if (in_array($tag, $disabledTags)) {
      throw new \Exception("Tag '{$tag}' is not allowed in secure mode.");
    }
  }

}
