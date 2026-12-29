<?php

declare(strict_types=1);

namespace Drupal\Tests\pathly\Unit;

use Drupal\pathly\Api\PathlyApiException;
use Drupal\pathly\Connector;
use Drupal\pathly\Controller\ReportController;
use Drupal\pathly\StatusReport;
use Drupal\pathly\UpdateWatcher;
use Drupal\pathly_test\FakeApi;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Tests the V7 routes: proof of ownership, "I updated", proposals.
 *
 * @group pathly
 */
#[Group('pathly')]
class SiteSignalsTest extends PathlyUnitTestBase {

  /**
   * A token in the format of Pathly.
   */
  protected const TOKEN = 'mockTokenAbcDef0123456789';

  /**
   * Routes of the site shop.test.
   */
  protected const PROOF_ROUTE = 'GET /v1/sites/shop.test/ownership-proof';
  protected const DEPLOYED_ROUTE = 'POST /v1/sites/shop.test/deployed';
  protected const PROPOSALS_ROUTE = 'GET /v1/sites/shop.test/proposals';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    if (!\function_exists('t')) {
      require_once $this->root . '/core/includes/bootstrap.inc';
    }
    require_once __DIR__ . '/../../../pathly.module';
  }

  /**
   * Connecting asks for the tag, and the head prints it.
   */
  public function testProofIsKeptAndPrinted(): void {
    $this->connected();
    FakeApi::reset([self::PROOF_ROUTE => [200, ['content' => self::TOKEN]]]);
    $this->assertTrue($this->connector()->syncProof());
    $this->assertSame(['name' => 'pathly-verification', 'content' => self::TOKEN], $this->connector()->proofTag());
    $this->assertSame('Bearer ' . self::KEY, FakeApi::$log[0]['headers']['Authorization']);

    $attachments = [];
    pathly_page_attachments($attachments);
    $meta = $attachments['#attached']['html_head'][0];
    $this->assertSame('pathly_site_verification', $meta[1]);
    $this->assertSame(['name' => 'pathly-verification', 'content' => self::TOKEN], $meta[0]['#attributes']);
    $this->assertContains(Connector::CACHE_TAG, $attachments['#cache']['tags']);
  }

  /**
   * Nothing is printed without a key or without a tag.
   */
  public function testNoTagBeforeTheConnection(): void {
    $attachments = [];
    pathly_page_attachments($attachments);
    $this->assertArrayNotHasKey('#attached', $attachments);

    $tag = ['name' => 'pathly-verification', 'content' => self::TOKEN];
    $this->container->get('state')->set(Connector::PROOF, $tag);
    $this->assertNull($this->connector()->proofTag());
    $this->assertFalse($this->connector()->retryProof());
    $this->assertSame([], FakeApi::$log);
  }

  /**
   * A route not deployed yet leaves no tag, and cron retries once an hour.
   */
  public function testRouteNotDeployedThenRetry(): void {
    $this->connected();
    FakeApi::reset();
    $this->assertFalse($this->connector()->syncProof());
    $this->assertNull($this->connector()->proofTag());
    $this->assertFalse($this->connector()->retryProof());
    $this->assertCount(1, FakeApi::$log);

    FakeApi::reset([self::PROOF_ROUTE => [200, ['name' => 'pathly-verif', 'content' => self::TOKEN]]]);
    $state = $this->container->get('state');
    $state->set(Connector::PROOF_ATTEMPT, \time() - Connector::PROOF_RETRY - 5);
    $this->assertTrue($this->connector()->retryProof());
    $this->assertSame('pathly-verif', $this->connector()->proofTag()['name']);
    $this->assertFalse($this->connector()->retryProof());
  }

  /**
   * A site without an address asks nothing.
   */
  public function testNoDomainNoCall(): void {
    $this->container->get('state')->set('pathly.api_key', self::KEY);
    $this->assertFalse($this->connector()->syncProof());
    $this->assertFalse($this->connector()->signalDeployed('manual'));
    $this->assertSame([], FakeApi::$log);
  }

  /**
   * Only a harmless tag is kept.
   */
  public function testHarmfulAnswersAreDropped(): void {
    foreach (self::harmfulAnswers() as $case => [$answer]) {
      $this->assertNull(Connector::sanitizeProof($answer), $case);
    }
  }

  /**
   * Answers that would break the page.
   */
  public static function harmfulAnswers(): array {
    return [
      'not an array' => ['x'],
      'no content' => [['name' => 'pathly-verification']],
      'content is not a string' => [['content' => 12]],
      'quote in the token' => [['content' => 'abcdefghijklmnop"><script>']],
      'token too short' => [['content' => 'short']],
      'bad name' => [['name' => 'Bad Name"', 'content' => 'abcdefghijklmnop0123']],
    ];
  }

  /**
   * The signal carries the domain and the cause, nothing else.
   */
  public function testSignalDeployed(): void {
    $this->connected();
    FakeApi::reset([self::DEPLOYED_ROUTE => [202, ['queued' => TRUE]]]);
    $this->assertTrue($this->connector()->signalDeployed('update_core'));
    $this->assertSame(
      ['url' => 'https://shop.test', 'source' => 'drupal', 'reason' => 'update_core'],
      FakeApi::$log[0]['body'],
    );
    $this->assertSame($this->container->get('state')->get(Connector::LAST_DEPLOY) > 0, TRUE);

    FakeApi::reset([self::DEPLOYED_ROUTE => [401, ['error' => 'key']]]);
    $this->assertFalse($this->connector()->signalDeployed('manual'));
  }

  /**
   * An update tells Pathly before the Flow is replayed.
   */
  public function testReplaySignalsFirst(): void {
    $this->connected(TRUE);
    FakeApi::reset([
      self::DEPLOYED_ROUTE => [202, []],
      'POST /v1/scenarios/' . self::FLOW . '/run' => [200, ['ok' => TRUE]],
    ]);
    $this->assertTrue($this->connector()->replay('cron', 'update_theme'));
    $this->assertSame([self::DEPLOYED_ROUTE, 'POST /v1/scenarios/' . self::FLOW . '/run'], \array_column(FakeApi::$log, 'route'));
    $this->assertSame('update_theme', FakeApi::$log[0]['body']['reason']);
  }

  /**
   * The cause comes from what changed: core, a theme, or a module.
   */
  public function testReason(): void {
    $watcher = $this->container->get('pathly.update_watcher');
    $base = ['drupal' => '11.0.0', 'module:token' => '1', 'theme:olivero' => '1'];
    $this->assertSame('update_module', $watcher->reason(NULL, $base));
    $this->assertSame('update_core', $watcher->reason($base, ['drupal' => '11.0.1'] + $base));
    $this->assertSame('update_theme', $watcher->reason($base, ['theme:olivero' => '2'] + $base));
    $this->assertSame('update_module', $watcher->reason($base, ['module:token' => '2'] + $base));
  }

  /**
   * The check keeps the versions and signals the right cause.
   */
  public function testCheckSignalsTheCause(): void {
    $this->connected(TRUE);
    FakeApi::reset([
      self::DEPLOYED_ROUTE => [202, []],
      'POST /v1/scenarios/' . self::FLOW . '/run' => [200, ['ok' => TRUE]],
    ]);
    $watcher = $this->container->get('pathly.update_watcher');
    $watcher->check('test');
    $this->assertSame($watcher->versions(), $this->container->get('state')->get(UpdateWatcher::VERSIONS));

    $this->installedModules['token'] = ['version' => '8.x-1.15'];
    $this->now += UpdateWatcher::MIN_INTERVAL;
    $this->assertTrue($watcher->check('test'));
    $this->assertSame('update_module', FakeApi::calls(self::DEPLOYED_ROUTE)[0]['body']['reason']);
  }

  /**
   * The report counts problems, tests passed and proposals.
   */
  public function testReportCounts(): void {
    $this->connected(TRUE);
    FakeApi::reset([
      'GET /v1/account' => [200, ['plan' => ['name' => 'Solo'], 'quotas' => []]],
      'GET /v1/scenarios/' . self::PING => [200, ['id' => self::PING, 'lastStatus' => 'ok']],
      'GET /v1/scenarios/' . self::FLOW => [200, ['id' => self::FLOW, 'lastStatus' => 'fail']],
      'GET /v1/runs' => [200, ['items' => [['id' => 'a', 'status' => 'ok'], ['id' => 'b', 'status' => 'ok']]]],
      self::PROPOSALS_ROUTE => [200, ['items' => [['id' => 'p1'], ['id' => 'p2'], ['id' => 'p3']]]],
    ]);
    $data = $this->container->get('pathly.status_report')->build();
    $this->assertSame([1, 4, 3], [$data['problems'], $data['passed'], $data['proposals']]);
  }

  /**
   * A route not deployed yet counts no proposal.
   */
  public function testReportWithoutProposalsRoute(): void {
    $this->connected();
    FakeApi::reset([
      'GET /v1/account' => [200, ['plan' => ['name' => 'Solo'], 'quotas' => []]],
      'GET /v1/scenarios/' . self::PING => [200, ['id' => self::PING, 'lastStatus' => 'ok']],
      'GET /v1/runs' => [200, ['items' => []]],
    ]);
    $data = $this->container->get('pathly.status_report')->build();
    $this->assertSame([0, 0, 0], [$data['problems'], $data['passed'], $data['proposals']]);
  }

  /**
   * Without a site domain, no proposal is asked for.
   */
  public function testReportWithoutSiteHost(): void {
    $this->connected();
    $this->container->get('state')->set(Connector::SITE_URL, 'not a url');
    FakeApi::reset([
      'GET /v1/account' => [200, ['plan' => ['name' => 'Solo'], 'quotas' => []]],
      'GET /v1/scenarios/' . self::PING => [200, ['id' => self::PING, 'lastStatus' => 'ok']],
      'GET /v1/runs' => [200, ['items' => []]],
    ]);
    $data = $this->container->get('pathly.status_report')->build();
    $this->assertSame(0, $data['proposals']);
    $this->assertSame([], FakeApi::calls(self::PROPOSALS_ROUTE));
  }

  /**
   * The client uses the site domain, and refuses anything else.
   */
  public function testClientRoutes(): void {
    $this->connected();
    FakeApi::reset([
      'GET /v1/sites/shop.test/status' => [200, ['ok' => TRUE]],
      self::PROPOSALS_ROUTE => [200, ['items' => [['id' => 'p']]]],
    ]);
    $client = $this->container->get('pathly.client');
    $this->assertSame(['ok' => TRUE], $client->siteStatus('Shop.Test'));
    $this->assertSame([['id' => 'p']], $client->proposals('shop.test'));
    $this->expectException(PathlyApiException::class);
    $client->proposals('shop.test/../account');
  }

  /**
   * The button tells Pathly and goes back to the report.
   */
  public function testDeployedButton(): void {
    $this->connected(TRUE);
    FakeApi::reset([
      self::DEPLOYED_ROUTE => [202, []],
      'POST /v1/scenarios/' . self::FLOW . '/run' => [200, ['ok' => TRUE]],
    ]);
    $controller = ReportController::create($this->container);
    $this->assertInstanceOf(RedirectResponse::class, $controller->deployed());
    $this->assertSame('manual', FakeApi::calls(self::DEPLOYED_ROUTE)[0]['body']['reason']);
    $this->assertCount(1, $this->messages('status'));

    FakeApi::reset([]);
    $this->container->get('state')->delete(Connector::FLOW_ID);
    $this->container->get('state')->delete(Connector::PING_ID);
    $controller->deployed();
    $this->assertCount(1, $this->messages('warning'));
  }

  /**
   * The render array carries the button address.
   */
  public function testRenderHasTheButton(): void {
    $this->assertArrayHasKey('#deployed_url', $this->container->get('pathly.status_report')->render());
    $this->assertInstanceOf(StatusReport::class, $this->container->get('pathly.status_report'));
  }

  /**
   * The real answer of the API gives the tag.
   */
  public function testTheRealAnswerOfTheApiGivesTheTag(): void {
    $answer = [
      'site' => 'shop.example',
      'verified' => FALSE,
      'metaTag' => '<meta name="pathly-verification" content="mockTokenAbcDef0123456789">',
      'metaValue' => 'mockTokenAbcDef0123456789',
      'instructions' => [],
    ];
    $this->assertSame(['name' => 'pathly-verification', 'content' => self::TOKEN], Connector::sanitizeProof($answer));
    $answer['metaTag'] = '<meta name="pathly-check" content="mockTokenAbcDef0123456789">';
    $this->assertSame('pathly-check', Connector::sanitizeProof($answer)['name']);
  }

}
