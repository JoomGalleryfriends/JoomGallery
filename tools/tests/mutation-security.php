<?php
/**
 * Isolated regression checks for mutation authorization.
 * Run: php -n tools/tests/mutation-security.php
 *
 * Uses the production model and controller authorization methods, with in-memory
 * records and an ACL double. Does not connect to or mutate a Joomla installation.
 */
namespace Joomgallery\Component\Joomgallery\Administrator\Helper {
  class JoomHelper
  {
    public static array $records = [];
    public static function getRecord($type, $id)
    {
      return self::$records[$type][$id] ?? false;
    }
  }
}

namespace Joomgallery\Component\Joomgallery\Administrator\Service\Access\Base {
  class AccessOwn
  {
    public static array $allowed = [];
    public static array $calls = [];
    public static function checkOwn($userId, $action, $asset, $recursive, $pk)
    {
      self::$calls[] = [$userId, $action, $asset, $recursive, $pk];
      return self::$allowed[$userId][$pk] ?? null;
    }
  }
}

namespace {
  define('_JEXEC', 1);
  define('_JOOM_OPTION', 'com_joomgallery');
  $root = dirname(__DIR__, 2);
  require $root . '/src/administrator/com_joomgallery/src/Service/Access/AccessInterface.php';

  use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
  use Joomgallery\Component\Joomgallery\Administrator\Service\Access\AccessInterface;

  class TestAcl implements AccessInterface
  {
    public array $grants = [];
    public array $calls = [];
    public function __construct(string $option = '') {}
    public function checkACL(string $action, string $asset = '', int $pk = 0, int $parent_pk = 0, bool $use_parent = false): bool
    {
      $key = implode(':', [$action, $asset, $pk, $parent_pk, (int) $use_parent]);
      $this->calls[] = $key;
      return $this->grants[$key] ?? false;
    }
    public function checkViewLevel($level): bool { return true; }
    public function changeOption(string $option, array $types, array $aclMap) {}
    public function setUser($user) {}
  }

  $checks = 0;
  function check(bool $result, string $message): void
  {
    global $checks;
    if(!$result)
    {
      throw new \RuntimeException($message);
    }
    $checks++;
  }


  function productionMethod(string $source, string $name): string
  {
    if(!preg_match('/  (?:public|protected) (?:static )?function ' . $name . '\\([^\\n]*\\)[^\\n]*\\n  \\{.*?\\n  \\}/s', str_replace("\r\n", "\n", $source), $match))
    {
      throw new \RuntimeException('Cannot extract model method ' . $name);
    }
    return str_replace('protected function', 'public function', $match[0]);
  }

  class TableFixture
  {
    public function __construct(public string $type) {}
    public function load($id): bool
    {
      $record = JoomHelper::getRecord($this->type, $id);
      if(!$record) { return false; }
      foreach(get_object_vars($record) as $key => $value) { $this->$key = $value; }
      return true;
    }
    public $id, $catid, $parent_id;
  }

  $baseSource = file_get_contents($root . '/src/administrator/com_joomgallery/src/Model/JoomAdminModel.php');
  $imageSource = str_replace("\r\n", "\n", file_get_contents($root . '/src/administrator/com_joomgallery/src/Model/ImageModel.php'));
  $modelMethods = '';
  foreach(['canEdit', 'canCreate', 'canCopy'] as $method)
  {
    $modelMethods .= productionMethod($baseSource, $method) . "\n";
  }
  $modelMethods .= productionMethod($imageSource, 'filterReadonlyFields');
  preg_match('/  public const READONLY_IMAGE_FIELDS = \\[.*?\\];/s', $imageSource, $fieldConstant);
  check(!empty($fieldConstant), 'Protected field list missing');
  foreach(['Image', 'Category'] as $type)
  {
    $saveSource = str_replace("\r\n", "\n", file_get_contents($root . '/src/administrator/com_joomgallery/src/Model/' . $type . 'Model.php'));
    $start = strpos($saveSource, '    $destinationId =');
    $end = strpos($saveSource, "\n    }", strpos($saveSource, '    if(!$allowed)', $start)) + strlen("\n    }");
    check($start !== false && $end > $start, 'Save authorization block missing');
    $guards[$type] = substr($saveSource, $start, $end - $start);
  }
  eval('namespace {
    use Joomgallery\\Component\\Joomgallery\\Administrator\\Helper\\JoomHelper;
    class TestText { public static function _($text) { return $text; } }
  }');
  eval('namespace {
    use Joomgallery\\Component\\Joomgallery\\Administrator\\Helper\\JoomHelper;
    use TestText as Text;
    class ModelHarness {
      public function __construct(public $acl, public $type) {}
      public function getAcl() { return $this->acl; }
      public function getTable() { return new TableFixture($this->type); }
      public function setError($error) {}
      ' . $fieldConstant[0] . $modelMethods . '
      public function saveImage($pk, $parentId, $sourceId) {
        $table = $this->getTable(); $data = ["catid" => $parentId]; $isCopy = $sourceId > 0;
        ' . $guards['Image'] . '
        return true;
      }
      public function saveCategory($pk, $parentId, $sourceId) {
        $table = $this->getTable(); $data = ["parent_id" => $parentId]; $isCopy = $sourceId > 0;
        ' . $guards['Category'] . '
        return true;
      }
    }
  }');
  // Test adapters supply in-memory records; production model methods make every decision.
  class SecurityChecks
  {
    public static function canEdit($acl, $type, $id): bool
    {
      return (new ModelHarness($acl, $type))->canEdit(JoomHelper::getRecord($type, $id));
    }
    public static function canCreate($acl, $id): bool
    {
      return (new ModelHarness($acl, 'category'))->canCreate(JoomHelper::getRecord('category', $id));
    }
    public static function canSave($acl, $type, $id, $parentId, $sourceId = 0): bool
    {
      $model = new ModelHarness($acl, $type);
      return $type === 'image' ? $model->saveImage($id, $parentId, $sourceId) : $model->saveCategory($id, $parentId, $sourceId);
    }
    public static function filterImageData($data, $record): array
    {
      return (new ModelHarness(new TestAcl(), 'image'))->filterReadonlyFields($data, $record);
    }
  }

  // Execute the actual controller methods without booting a Joomla application.
  $controllerSource = file_get_contents($root . '/src/administrator/com_joomgallery/src/Controller/JoomFormController.php');
  $methods = '';
  foreach(['allowAdd', 'allowEdit'] as $name)
  {
    if(!preg_match('/  protected function ' . $name . '\\([^\\n]*\\)\\n  \\{.*?\\n  \\}/s', str_replace("\r\n", "\n", $controllerSource), $match))
    {
      throw new \RuntimeException('Cannot extract controller method ' . $name);
    }
    $methods .= str_replace('protected function', 'public function', $match[0]) . "\n";
  }
  eval('namespace Joomgallery\\Component\\Joomgallery\\Administrator\\Helper;
    class ControllerHarness {
      public $context = "com_joomgallery.image.save";
      public $task = "save";
      public function __construct(public $acl) {}
      public function getAcl() { return $this->acl; }
      public function getModel($name, $prefix) { return new \\ModelHarness($this->acl, strtolower($name)); }
      ' . $methods . '
    }');

  JoomHelper::$records = [
    'category' => [
      1 => (object) ['id' => 1, 'parent_id' => 0],
      10 => (object) ['id' => 10, 'parent_id' => 1],
      20 => (object) ['id' => 20, 'parent_id' => 1],
      30 => (object) ['id' => 30, 'parent_id' => 10],
    ],
    'image' => [
      2 => (object) ['id' => 2, 'catid' => 10],
      3 => (object) ['id' => 3, 'catid' => 20],
    ],
  ];
  // Exercise the production create-vs-upload branch, including its own-upload fallback.
  $accessSource = str_replace("\r\n", "\n", file_get_contents($root . '/src/administrator/com_joomgallery/src/Service/Access/Access.php'));
  $start = strpos($accessSource, '    // Image creation/copying is distinct from uploading.');
  $end = strpos($accessSource, '    // Prepare action', $start);
  check($start !== false && $end !== false, 'Create authorization branch missing');
  $createBranch = substr($accessSource, $start, $end - $start);
  eval('namespace Joomgallery\\Component\\Joomgallery\\Administrator\\Service\\Access;
    use Joomgallery\\Component\\Joomgallery\\Administrator\\Service\\Access\\Base\\AccessOwn;
    class CreationAcl extends \\TestAcl {
      public $user;
      public $prefix = "joom";
      public $option = "com_joomgallery";
      public function checkACL(string $action, string $asset = "", int $pk = 0, int $parent_pk = 0, bool $use_parent = false): bool {
        ' . $createBranch . '
        return parent::checkACL($action, $asset, $pk, $parent_pk, $use_parent);
      }
    }');
  $acl = new \Joomgallery\Component\Joomgallery\Administrator\Service\Access\CreationAcl();
  $acl->user = (object) ['id' => 7];
  $controller = new \Joomgallery\Component\Joomgallery\Administrator\Helper\ControllerHarness($acl);

  // Permission decisions may be granted by the ACL's normal or own-item rules.
  $acl->grants = ['edit:image:2:10:1' => true];
  check($controller->allowEdit(['id' => 2, 'catid' => 20]), 'Editing must use the stored category');
  check(end($acl->calls) === 'edit:image:2:10:1', 'Forged category reached ACL');
  check(!$controller->allowEdit(['id' => 3, 'catid' => 10]), 'Foreign image became editable');
  check($controller->allowEdit(['record' => 2, 'catid' => 20], 'record'), 'Primary key argument ignored');
  check(!SecurityChecks::canEdit($acl, 'image', 0), 'Replacement must require an existing image');
  check(!SecurityChecks::canEdit($acl, 'image', 999), 'Missing image accepted');
  check(!SecurityChecks::canCreate($acl, 10), 'Edit permission granted create');
  check(!SecurityChecks::canSave($acl, 'image', 0, 10, 2), 'Edit permission granted copy');
  check(SecurityChecks::canSave($acl, 'image', 2, 10), 'Legitimate unchanged-category edit denied');
  check(!SecurityChecks::canSave($acl, 'image', 2, 20), 'Move lacks destination authorization');
  $acl->grants['add:category:0:20:1'] = true;
  check(SecurityChecks::canSave($acl, 'image', 2, 20), 'Authorized move denied');
  unset($acl->grants['edit:image:2:10:1']);
  check(!SecurityChecks::canSave($acl, 'image', 2, 20), 'Destination create granted source edit');

  // Create-only identities can create and copy, but cannot update or replace.
  $acl->grants = ['add:category:0:10:1' => true, 'add:category:0:20:1' => true];
  check($controller->allowAdd(['catid' => 10]), 'Image creation did not use core.create scope');
  check(!$controller->allowEdit(['id' => 2, 'catid' => 10]), 'Create permission granted replacement');
  check(SecurityChecks::canSave($acl, 'image', 0, 20, 2), 'Copy incorrectly requires edit');
  check(!SecurityChecks::canSave($acl, 'image', 2, 20, 2), 'Copy overwrites source');
  check(!SecurityChecks::canSave($acl, 'image', 0, 20, 999), 'Copy accepted missing source');
  check(!SecurityChecks::canSave($acl, 'image', 0, 999, 2), 'Copy accepted missing destination');
  unset($acl->grants['add:category:0:10:1']);
  check(!SecurityChecks::canSave($acl, 'image', 0, 20, 2), 'Copy accepted unauthorized source scope');
  $acl->grants['add:image:0:10:1'] = true;
  check(!$controller->allowAdd(['catid' => 10]), 'Upload permission alone granted create');

  $controller->context = 'com_joomgallery.usercategory.save';
  $acl->grants = ['edit:category:30:0:0' => true];
  check($controller->allowEdit(['id' => 30]), 'Category edit denied');
  check(!$controller->allowAdd(['parent_id' => 10]), 'Category edit granted create');
  check(!SecurityChecks::canSave($acl, 'category', 0, 10, 30), 'Category edit granted copy');
  check(!SecurityChecks::canSave($acl, 'category', 30, 20), 'Category move lacks destination create');
  $acl->grants['add:category:0:20:1'] = true;
  check(SecurityChecks::canSave($acl, 'category', 30, 20), 'Authorized category move denied');
  $acl->grants = ['add:category:0:10:1' => true, 'add:category:0:20:1' => true];
  check($controller->allowAdd(['parent_id' => 10]), 'Category creation denied');
  check(SecurityChecks::canSave($acl, 'category', 0, 20, 30), 'Category copy requires edit');
  check(!$controller->allowEdit(['id' => 30]), 'Category create granted edit');
  check(!SecurityChecks::canSave($acl, 'category', -1, 10), 'Negative ID accepted');
  check(!SecurityChecks::canEdit($acl, 'category', 1), 'Root category editable');
  check(!SecurityChecks::canSave($acl, 'category', 0, 10, 1), 'Root category copy accepted');

  // Existing upload-in-own grants remain an image creation/copy alternative only.
  $acl->grants = [];
  \Joomgallery\Component\Joomgallery\Administrator\Service\Access\Base\AccessOwn::$allowed = [7 => [10 => true]];
  check(SecurityChecks::canSave($acl, 'image', 0, 10), 'Upload-in-own creation alternative lost');
  check(SecurityChecks::canSave($acl, 'image', 0, 10, 2), 'Upload-in-own copy alternative lost');
  check(!SecurityChecks::canSave($acl, 'image', 0, 20), 'Upload-in-own escaped its category');
  check(!SecurityChecks::canEdit($acl, 'image', 2), 'Upload-in-own granted replacement');
  check(!SecurityChecks::canCreate($acl, 10), 'Upload-in-own granted category creation');
  $calls = \Joomgallery\Component\Joomgallery\Administrator\Service\Access\Base\AccessOwn::$calls;
  check(in_array([7, 'joom.upload.inown', 'com_joomgallery.category.10', true, 10], $calls, true), 'Wrong own-upload scope or identity');
  \Joomgallery\Component\Joomgallery\Administrator\Service\Access\Base\AccessOwn::$allowed = [7 => [10 => false]];
  check(!SecurityChecks::canSave($acl, 'image', 0, 10), 'Explicit own-upload denial ignored');

  // Forged read-only values cannot overwrite stored fields or seed new records.
  $record = (object) array_fill_keys(ModelHarness::READONLY_IMAGE_FIELDS, 7);
  $record->approved = 0;
  $forged = array_fill_keys(ModelHarness::READONLY_IMAGE_FIELDS, 999);
  $forged['title'] = 'Allowed title';
  $updated = SecurityChecks::filterImageData($forged, $record);
  foreach(ModelHarness::READONLY_IMAGE_FIELDS as $field)
  {
    check($updated[$field] === $record->$field, 'Read-only field changed: ' . $field);
  }
  check($updated['title'] === 'Allowed title', 'Editable title removed');
  $created = SecurityChecks::filterImageData($forged, null);
  foreach(ModelHarness::READONLY_IMAGE_FIELDS as $field)
  {
    check(!array_key_exists($field, $created), 'Client seeded read-only field: ' . $field);
  }
  echo $checks . " mutation security checks passed.\n";
}