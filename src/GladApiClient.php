<?php

namespace Drupal\glad_widgets;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * Talks to the Glad API to discover which modules an institution can use.
 */
class GladApiClient {

  /**
   * Sub-page => [label, feature codes]. Any one enabled code is enough.
   *
   * The first code is the current one in the Glad package system, the rest are
   * older codes that some institutions still have.
   */
  protected const MODULE_MAP = [
    'catering' => ['Toitlustamine / menüü', ['CATERING_SYSTEM', 'CATERING']],
    'diary' => ['Päevik', ['JOURNALING', 'DIARY']],
    'students' => ['Õpilased', ['STUDENT_CLASSES', 'STUDENTS']],
    'timetable' => ['Tunniplaan', ['SCHEDULE_PLANNING', 'TIMETABLE']],
    'subjects' => ['Õppeained', ['ACADEMIC_STRUCTURE', 'SUBJECTS']],
    'groups' => ['Rühmad', ['STUDENT_CLASSES', 'GROUPS']],
    'classes' => ['Klassid', ['STUDENT_CLASSES', 'CLASSES']],
    'grades' => ['Hindamine', ['GRADING_SYSTEM', 'GRADING']],
    'exams' => ['Kontrolltööd', ['GRADING_SYSTEM', 'EXAMS']],
  ];

  public function __construct(
    protected ClientInterface $httpClient,
    protected ConfigFactoryInterface $configFactory,
    protected LoggerInterface $logger,
  ) {}

  /**
   * Returns available modules for the configured institution.
   *
   * @return array
   *   Array keyed by sub-page machine name => label. Empty on failure.
   */
  public function getAvailableModules(): array {
    $config = $this->configFactory->get('glad_widgets.settings');
    $uuid = $config->get('institution_uuid');
    $token = $config->get('api_token');
    $baseUrl = rtrim((string) $config->get('api_base_url'), '/');

    if (empty($uuid) || empty($baseUrl)) {
      return [];
    }

    try {
      $features = $this->fetchFeaturesByInstitution($baseUrl, $uuid, $token);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Glad API request failed: @message', ['@message' => $e->getMessage()]);
      return [];
    }

    $modules = [];
    foreach (self::MODULE_MAP as $subPage => [$label, $codes]) {
      if (array_filter(array_intersect_key($features, array_flip($codes)))) {
        $modules[$subPage] = $label;
      }
    }

    return $modules;
  }

  /**
   * Fetches the features-by-institution response.
   */
  protected function fetchFeaturesByInstitution(string $baseUrl, string $uuid, ?string $token): array {
    $headers = ['Accept' => 'application/json'];
    if (!empty($token)) {
      $headers['Authorization'] = 'Bearer ' . $token;
    }

    $response = $this->httpClient->request('GET', "{$baseUrl}/api/admin/institutions/{$uuid}/features-by-institution", [
      'headers' => $headers,
      'timeout' => 10,
    ]);

    $body = (string) $response->getBody();
    $data = json_decode($body, TRUE);

    return $data['features'] ?? [];
  }

  /**
   * Returns the human label for a module (sub-page) machine name.
   */
  public function getModuleLabel(string $subPage): string {
    return self::MODULE_MAP[$subPage][0] ?? $subPage;
  }

}
