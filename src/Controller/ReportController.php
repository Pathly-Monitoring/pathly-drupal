<?php

declare(strict_types=1);

namespace Drupal\pathly\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\pathly\Connector;
use Drupal\pathly\StatusReport;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reports, Pathly: Ping and Flow status, last failure, plan and quotas.
 */
class ReportController extends ControllerBase {

  /**
   * Builds the controller.
   */
  public function __construct(protected StatusReport $report, protected Connector $connector) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('pathly.status_report'), $container->get('pathly.connector'));
  }

  /**
   * Button "I just updated my site": tells Pathly, which replays the tests.
   *
   * The route needs the CSRF token of the link, because it changes something.
   */
  public function deployed(): RedirectResponse {
    if ($this->connector->replay('manual', 'manual')) {
      $this->messenger()->addStatus($this->t('Pathly was told that your site changed. It replays the tests now.'));
    }
    else {
      $this->messenger()->addWarning($this->t('The signal could not be sent now. Pathly will still see the change at its next check.'));
    }
    return new RedirectResponse(Url::fromRoute('pathly.report')->toString());
  }

  /**
   * The report page.
   */
  public function page(): array {
    return $this->report->render();
  }

}
