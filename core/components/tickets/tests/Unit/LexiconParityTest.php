<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Lexicon contract (#261): every key shipped in English exists in
 * ru/uk/de with the same key set per topic file, and no English
 * value is empty. Missing translations render as raw keys on
 * localized installs, so parity is enforced here instead of by
 * reviewer memory.
 */
class LexiconParityTest extends TestCase
{
    /** @var string[] */
    private static $languages = array('en', 'ru', 'uk', 'de');

    /** @var string[] */
    private static $topics = array('default', 'permissions', 'properties', 'setting');

    /**
     * @return array<string, string>
     */
    private function loadLexicon(string $language, string $topic): array
    {
        $file = dirname(__DIR__, 2) . '/lexicon/' . $language . '/' . $topic . '.inc.php';
        $this->assertFileExists($file);
        $_lang = array();
        include $file;
        if ($topic === 'default') {
            // default.inc.php pulls setting.inc.php via include_once:
            // on a second load in this process the setting keys would
            // vanish. Re-include it plainly to keep the key set stable.
            include dirname($file) . '/setting.inc.php';
        }

        return $_lang;
    }

    public function testLexiconKeyParityAcrossLanguages(): void
    {
        foreach (self::$topics as $topic) {
            $english = $this->loadLexicon('en', $topic);
            $this->assertNotEmpty($english, 'English lexicon topic must not be empty: ' . $topic);
            foreach (self::$languages as $language) {
                if ($language === 'en') {
                    continue;
                }
                $translated = $this->loadLexicon($language, $topic);
                $missing = array_values(array_diff(array_keys($english), array_keys($translated)));
                $extra = array_values(array_diff(array_keys($translated), array_keys($english)));
                $this->assertSame(
                    array(),
                    $missing,
                    $language . '/' . $topic . ' is missing keys: ' . implode(', ', $missing)
                );
                $this->assertSame(
                    array(),
                    $extra,
                    $language . '/' . $topic . ' has keys absent from en: ' . implode(', ', $extra)
                );
            }
        }
    }

    public function testLexiconValuesAreNotEmptyInAllLanguages(): void
    {
        foreach (self::$languages as $language) {
            foreach (self::$topics as $topic) {
                foreach ($this->loadLexicon($language, $topic) as $key => $value) {
                    $this->assertNotSame(
                        '',
                        trim((string)$value),
                        'Empty lexicon value: ' . $language . '/' . $topic . ' ' . $key
                    );
                }
            }
        }
    }
}
