<?php
/**
 * Minimal MODX 2 stubs for unit tests without a live MODX core.
 *
 * Extracted from the former standalone harness
 * _build/test.comment-jevix-contract.php (see #227). These classes
 * intentionally use the global MODX 2 names: the production
 * processors extend modObjectCreateProcessor / modObjectUpdateProcessor
 * and type-hint modX, so the stubs must declare the same symbols.
 * Integration tests never load this file (see tests/bootstrap.php).
 */

class modX
{
    const LOG_LEVEL_DEBUG = 1;
    const LOG_LEVEL_INFO = 2;
    const LOG_LEVEL_ERROR = 3;
    const LOG_LEVEL_WARN = 4;

    public $context;
    public $error;
    public $lexicon;
    public $cacheManager;
    public $user;
    public $jevixInstalled = true;
    public $logs = array();
    public $request;
    public $service;
    /** @var array|null null = allow everything (legacy default) */
    public $permissionList = null;

    public function __construct()
    {
        $this->context = new class {
            public $key = 'web';

            public function get($k)
            {
                return $k === 'key' ? 'web' : null;
            }
        };
        $this->lexicon = new class {
            public function load()
            {
            }
        };
        $this->cacheManager = new class {
            public $store = array();
            public $deleted = array();

            public function get($key)
            {
                return $this->store[$key] ?? null;
            }

            public function set($key, $value, $ttl = 0)
            {
                $this->store[$key] = $value;
            }

            public function delete($key)
            {
                $this->deleted[] = $key;
                unset($this->store[$key]);
            }
        };
        $this->error = new class {
            public function reset()
            {
            }
        };
        $this->request = new class {
            public function getClientIp()
            {
                return array('ip' => '127.0.0.1');
            }
        };
        $this->user = new class {
            public $id = 0;
            public $authenticated = false;

            public function get($key)
            {
                return false;
            }

            public function hasSessionContext($context)
            {
                return $this->authenticated;
            }

            public function isAuthenticated($context)
            {
                return $this->authenticated;
            }
        };
    }

    public function getOption($key, $options = null, $default = null)
    {
        return $default;
    }

    public function getService($name, $class = '', $path = '')
    {
        return $this->service;
    }

    /** @var array<string, int> per-class getCount overrides for tests */
    public $stubCounts = array();

    public function addPackage($name, $path = '')
    {
    }

    public function runProcessor($action = '', $data = array(), $options = array())
    {
        return array('action' => $action);
    }

    public function getCount($class, $criteria = null)
    {
        $class = self::normalizeClass($class);
        if (array_key_exists($class, $this->stubCounts)) {
            return $this->stubCounts[$class];
        }

        return $class === 'TicketThread' ? 1 : 0;
    }

    /**
     * Map MODX 3 FQCN strings used by the spike-ported code to the
     * stub's short MODX 2 names.
     */
    public static function normalizeClass($class)
    {
        if (!is_string($class)) {
            return $class;
        }
        foreach (array('tickets\\Model\\', 'MODX\\Revolution\\') as $prefix) {
            if (strpos($class, $prefix) === 0) {
                return substr($class, strlen($prefix));
            }
        }

        return $class;
    }

    public function getFieldMeta($class)
    {
        return array_fill_keys(array(
            'createdby',
            'createdon',
            'deleted',
            'deletedby',
            'deletedon',
            'editedby',
            'editedon',
            'email',
            'ip',
            'name',
            'parent',
            'properties',
            'published',
            'raw',
            'text',
            'thread',
        ), true);
    }

    public function getObject($class, $criteria = null)
    {
        $class = self::normalizeClass($class);
        if ($class === 'modSnippet') {
            return $this->jevixInstalled ? (object)array('name' => 'Jevix') : null;
        }
        if ($class === 'TicketThread') {
            $thread = new CommentTestObject();
            $thread->fromArray(array('id' => 1, 'properties' => array()));

            return $thread;
        }

        return null;
    }

    public function hasPermission($permission)
    {
        return $this->permissionList === null || in_array($permission, $this->permissionList, true);
    }

    public function lexicon($key, $placeholders = array())
    {
        return $key;
    }

    public function log($level, $message)
    {
        $this->logs[] = array($level, $message);
    }

    public function stripTags($value)
    {
        return strip_tags((string)$value);
    }
}

class modProcessorResponse
{
    public $modx;
    public $response;

    public function __construct(modX &$modx, $response = array())
    {
        $this->modx = &$modx;
        $this->response = $response;
    }

    public function isError()
    {
        return empty($this->response) || !is_array($this->response) || empty($this->response['success']);
    }

    public function getMessage()
    {
        return isset($this->response['message']) ? $this->response['message'] : '';
    }

    public function getResponse()
    {
        return $this->response;
    }
}

class modObjectCreateProcessor
{
    public $modx;
    public $object;
    public $properties = array();
    public $fieldErrors = array();

    public function addFieldError($field, $message)
    {
        $this->fieldErrors[$field] = $message;
    }

    public function beforeSet()
    {
        return true;
    }

    public function beforeSave()
    {
        return true;
    }

    public function getProperties()
    {
        return $this->properties;
    }

    public function getProperty($key, $default = null)
    {
        return array_key_exists($key, $this->properties) ? $this->properties[$key] : $default;
    }

    public function process()
    {
        if (method_exists($this, 'checkPermissions') && !$this->checkPermissions()) {
            return false;
        }

        $beforeSet = $this->beforeSet();
        if ($beforeSet !== true) {
            return $beforeSet;
        }

        $this->object->fromArray($this->properties);
        $beforeSave = $this->beforeSave();
        if ($beforeSave !== true) {
            return $beforeSave;
        }

        $this->object->save();

        return true;
    }

    public function setProperties(array $properties)
    {
        $this->properties = array_merge($this->properties, $properties);
    }

    public function setProperty($key, $value)
    {
        $this->properties[$key] = $value;
    }

    public function unsetProperty($key)
    {
        unset($this->properties[$key]);
    }
}

class modObjectUpdateProcessor extends modObjectCreateProcessor
{
}

class CommentTestObject
{
    public $savedValues = array();
    public $saveCalls = 0;
    public $values = array();

    public function __get($key)
    {
        return $this->values[$key] ?? null;
    }

    public function __set($key, $value)
    {
        $this->values[$key] = $value;
    }

    public function __isset($key)
    {
        return isset($this->values[$key]);
    }

    public function fromArray(array $values)
    {
        $this->values = array_merge($this->values, $values);
    }

    public function get($key)
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : null;
    }

    public function getOne($alias)
    {
        return null;
    }

    public function save()
    {
        $this->saveCalls++;
        $this->savedValues = $this->values;

        return true;
    }
}

// The MODX 3 spike namespaces the Tickets service under Tickets\,
// whose constructor type-hints \MODX\Revolution\modX; alias the
// stub so unit tests can instantiate it (spike branch only).
class_alias('modX', 'MODX\\Revolution\\modX');

// Stub for the MODX 3 processor response (spike branch): the real
// class lives in MODX\Revolution\Processors and the unit harness
// only needs success/isError/message behavior.
eval('namespace MODX\\Revolution\\Processors; class ProcessorResponse { public $modx; public $response; public function __construct($modx = null, $response = array()) { $this->modx = $modx; $this->response = $response; } public function isError() { return empty($this->response[\'success\']); } public function getMessage() { return isset($this->response[\'message\']) ? $this->response[\'message\'] : \'\'; } }');

// Stub MODX 3 processor bases (spike branch): the ported Tickets
// processors extend these; behavior mirrors the MODX 2 stubs above.
eval('namespace MODX\\Revolution\\Processors\\Model; class CreateProcessor extends \\modObjectCreateProcessor {} class UpdateProcessor extends \\modObjectUpdateProcessor {} class GetProcessor extends \\modObjectCreateProcessor { public function initialize() { return true; } public function cleanup() { return $this->success("", $this->object ? $this->object->toArray() : array()); } public function success($msg = "", $object = null) { return new \\MODX\\Revolution\\Processors\\ProcessorResponse($this->modx, array("success" => true, "message" => $msg, "object" => $object)); } }');
