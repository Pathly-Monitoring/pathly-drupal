<?php

declare(strict_types=1);

namespace Drupal\Tests\pathly\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every language of the module has the same keys as the French file.
 *
 * @group pathly
 */
#[Group('pathly')]
class TranslationsTest extends TestCase {

  /**
   * Message identifiers of a .po file.
   */
  protected static function ids(string $language): array {
    $source = \file_get_contents(__DIR__ . '/../../../translations/' . $language . '.po');
    \preg_match_all('/^msgid "(.+)"$/m', $source, $matches);
    return $matches[1];
  }

  /**
   * No key is missing or left empty, in each language.
   */
  public function testSameKeysAsFrench(): void {
    foreach (self::languages() as [$language]) {
      $this->assertEqualsCanonicalizing(self::ids('fr'), self::ids($language), $language);
      $source = \file_get_contents(__DIR__ . '/../../../translations/' . $language . '.po');
      $this->assertDoesNotMatchRegularExpression('/^msgstr(\[\d\])? ""\n\n/m', $source, $language);
      $this->assertStringNotContainsString('Lumi', $source, $language);
    }
  }

  /**
   * Languages of the module besides English.
   */
  public static function languages(): array {
    return ['es' => ['es'], 'de' => ['de'], 'it' => ['it'], 'pt-br' => ['pt-br']];
  }

  /**
   * Each string of the code has its French translation.
   */
  public function testCodeStringsAreTranslated(): void {
    $known = self::ids('fr');
    $files = \array_merge(\glob(__DIR__ . '/../../../src/*.php'), \glob(__DIR__ . '/../../../src/*/*.php'));
    foreach ($files as $file) {
      \preg_match_all("/->t\('([^']+)'/", (string) \file_get_contents($file), $matches);
      foreach ($matches[1] as $text) {
        $text = \stripslashes($text);
        $escaped = \str_replace('"', '\\"', $text);
        $this->assertContains($escaped, $known, $file . ': ' . $text);
      }
    }
  }

}
