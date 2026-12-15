<?php

declare(strict_types=1);

namespace ModxPro\Tickets\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Build-time metadata contract (#261): every snippet property in
 * _build/properties/*.php references a lexicon description key that
 * exists in en/properties.inc.php, and every system setting in
 * _build/data/transport.settings.php has name/description/area
 * lexicon keys in en/setting.inc.php. The _build tree only exists
 * in a repository checkout (not in the installed package), so
 * these tests skip there.
 */
class PropertiesParityTest extends TestCase
{
    /**
     * Repository root (_build lives next to core/).
     */
    private function buildPath(string $relative): ?string
    {
        $path = dirname(__DIR__, 5) . '/_build/' . $relative;

        return is_file($path) ? $path : null;
    }

    /**
     * @return array<string, string>
     */
    private function loadLexicon(string $topic): array
    {
        $_lang = array();
        include dirname(__DIR__, 2) . '/lexicon/en/' . $topic . '.inc.php';

        return $_lang;
    }

    /**
     * @param mixed $node
     * @param string[] $found
     */
    private function collectDescKeys($node, array &$found): void
    {
        if (!is_array($node)) {
            return;
        }
        foreach ($node as $key => $value) {
            if ($key === 'desc' && is_string($value) && $value !== '') {
                $found[] = $value;
            }
            if (is_array($value)) {
                $this->collectDescKeys($value, $found);
            }
        }
    }

    public function testSnippetPropertyDescriptionsExistInLexicon(): void
    {
        $propertiesFile = $this->buildPath('properties/properties.comments.php');
        if ($propertiesFile === null) {
            $this->markTestSkipped('_build tree not present (installed package run).');
        }
        $lexicon = $this->loadLexicon('properties');

        $buildProperties = dirname($propertiesFile);
        $files = glob($buildProperties . '/properties.*.php');
        $this->assertNotEmpty($files);
        sort($files);
        foreach ($files as $file) {
            $properties = include $file;
            $this->assertIsArray($properties, $file);
            $descKeys = array();
            $this->collectDescKeys($properties, $descKeys);
            foreach (array_unique($descKeys) as $descKey) {
                $this->assertArrayHasKey(
                    $descKey,
                    $lexicon,
                    basename($file) . ' references missing lexicon key: ' . $descKey
                );
            }
        }
    }

    public function testSystemSettingLexiconKeysExist(): void
    {
        $settingsFile = $this->buildPath('data/transport.settings.php');
        if ($settingsFile === null) {
            $this->markTestSkipped('_build tree not present (installed package run).');
        }
        if (!defined('PKG_NAME_LOWER')) {
            define('PKG_NAME_LOWER', 'tickets');
        }

        // Execute the transport file against a capturing stub: it
        // only needs newObject()->fromArray() per setting.
        $captured = array();
        $modx = new class($captured) {
            /** @var array<int, array<string, mixed>> */
            private $captured;

            public function __construct(array &$captured)
            {
                $this->captured = &$captured;
            }

            public function newObject(string $class)
            {
                $self = $this;
                return new class($class, $self) {
                    /** @var string */
                    private $class;
                    /** @var object */
                    private $owner;

                    public function __construct(string $class, object $owner)
                    {
                        $this->class = $class;
                        $this->owner = $owner;
                    }

                    public function fromArray(array $data, string $prefix = '', bool $prefixSplit = false, bool $preserve = false): void
                    {
                        $this->owner->capture($data);
                    }
                };
            }

            /**
             * @param array<string, mixed> $data
             */
            public function capture(array $data): void
            {
                $this->captured[] = $data;
            }
        };
        include $settingsFile;
        $this->assertNotEmpty($captured, 'No system settings captured from transport.settings.php');

        $lexicon = $this->loadLexicon('setting');
        foreach ($captured as $setting) {
            $key = (string)($setting['key'] ?? '');
            $this->assertNotSame('', $key);
            $this->assertArrayHasKey(
                'setting_' . $key,
                $lexicon,
                'Missing setting lexicon name for: ' . $key
            );
            $this->assertArrayHasKey(
                'setting_' . $key . '_desc',
                $lexicon,
                'Missing setting lexicon description for: ' . $key
            );
            if (!empty($setting['area'])) {
                $this->assertArrayHasKey(
                    'area_' . $setting['area'],
                    $lexicon,
                    'Missing setting area lexicon key for area: ' . $setting['area']
                );
            }
        }
    }

    public function testPermissionTemplatesMatchLexicon(): void
    {
        $templatesFile = $this->buildPath('data/transport.policytemplates.php');
        if ($templatesFile === null) {
            $this->markTestSkipped('_build tree not present (installed package run).');
        }
        if (!defined('PKG_NAME_LOWER')) {
            define('PKG_NAME_LOWER', 'tickets');
        }

        // Execute the transport file against a capturing stub: it
        // builds template objects and addMany()s permission objects.
        $registry = new class {
            /** @var array<int, object> */
            public $objects = array();
        };
        $makeObject = function (string $class) use ($registry) {
            return new class($class, $registry) {
                /** @var string */
                private $class;
                /** @var object */
                private $registry;
                /** @var array<string, mixed> */
                public $data = array();
                /** @var array<int, object> */
                public $many = array();

                public function __construct(string $class, object $registry)
                {
                    $this->class = $class;
                    $this->registry = $registry;
                    $registry->objects[] = $this;
                }

                public function fromArray(array $data, string $prefix = '', bool $prefixSplit = false, bool $preserve = false): void
                {
                    $this->data = $data;
                }

                public function addMany(array $objects): void
                {
                    $this->many = $objects;
                }
            };
        };
        $modx = new class($makeObject) {
            /** @var callable */
            private $makeObject;

            public function __construct(callable $makeObject)
            {
                $this->makeObject = $makeObject;
            }

            public function newObject(string $class)
            {
                return ($this->makeObject)($class);
            }
        };
        include $templatesFile;

        $permissionNames = array();
        foreach ($registry->objects as $object) {
            foreach ($object->many as $permission) {
                if (!empty($permission->data['name'])) {
                    $permissionNames[] = (string)$permission->data['name'];
                }
            }
        }
        $this->assertNotEmpty($permissionNames, 'No permissions captured from transport.policytemplates.php');

        $_lang = array();
        include dirname(__DIR__, 2) . '/lexicon/en/permissions.inc.php';
        $missing = array_values(array_diff($permissionNames, array_keys($_lang)));
        $extra = array_values(array_diff(array_keys($_lang), $permissionNames));
        $this->assertSame(array(), $missing, 'Permissions without lexicon keys: ' . implode(', ', $missing));
        $this->assertSame(array(), $extra, 'Lexicon permissions not used by any template: ' . implode(', ', $extra));
    }
}
