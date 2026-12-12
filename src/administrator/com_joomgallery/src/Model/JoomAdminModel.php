<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Model;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomgallery\Component\Joomgallery\Administrator\Service\Access\AccessInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use Joomla\Utilities\ArrayHelper;

/**
 * Base model class for JoomGallery administration views
 *
 * @package JoomGallery
 * @since   4.0.0
 */
abstract class JoomAdminModel extends AdminModel
{
  /**
   * Alias to manage history control
   *
   * @access  public
   * @var     string
   */
  public $typeAlias = '';

  /**
   * Joomla application class
   *
   * @access  protected
   * @var     Joomla\CMS\Application\AdministratorApplication
   */
  protected $app;

  /**
   * Joomla user object
   *
   * @access  protected
   * @var     Joomla\CMS\User\User
   */
  protected $user;

  /**
   * JoomGallery extension class
   *
   * @access  protected
   * @var     Joomgallery\Component\Joomgallery\Administrator\Extension\JoomgalleryComponent
   */
  protected $component;

  /**
   * JoomGallery access service
   *
   * @access  protected
   * @var     AccessInterface
   */
  protected $acl = null;

  /**
   * The prefix to use with controller messages.
   *
   * @access  protected
   * @var     string
   */
  protected $text_prefix = _JOOM_OPTION_UC;

  /**
   * Item object
   *
   * @access  protected
   * @var     object
   */
  protected $item = null;

  /**
   * Item type
   *
   * @access  protected
   * @var     string
   */
  protected $type = 'image';

  /**
   * Constructor.
   *
   * @param   array                 $config       An array of configuration options (name, state, dbo, table_path, ignore_request).
   * @param   MVCFactoryInterface   $factory      The factory.
   * @param   FormFactoryInterface  $formFactory  The form factory.
   *
   * @since   4.0.0
   * @throws  \Exception
   */
  public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?FormFactoryInterface $formFactory = null)
  {
    parent::__construct($config, $factory, $formFactory);

    $this->app       = Factory::getApplication('administrator');
    $this->component = $this->app->bootComponent(_JOOM_OPTION);
    $this->user      = $this->component->getMVCFactory()->getIdentity();
    $this->typeAlias = _JOOM_OPTION . '.' . $this->type;
  }

  /**
   * Returns a reference to the a Table object, always creating it.
   *
   * @param   string  $type    The table type to instantiate
   * @param   string  $prefix  A prefix for the table class name. Optional.
   * @param   array   $config  Configuration array for model. Optional.
   *
   * @return  Table    A database object
   *
   * @since   4.0.0
   */
  public function getTable($type = 'Image', $prefix = 'Administrator', $config = [])
  {
    return parent::getTable($this->type, $prefix, $config);
  }

  /**
   * Method to get parameters from model state.
   *
   * @return  Registry[]   List of parameters
   * @since   4.0.0
   */
  public function getParams(): array
  {
    $params = [
      'component' => $this->getState('parameters.component'),
      'menu'               => $this->getState('parameters.menu'),
      'configs'            => $this->getState('parameters.configs'),
    ];

    return $params;
  }

  /**
   * Method to get the access service class.
   *
   * @return  AccessInterface   Object on success, false on failure.
   * @since   4.0.0
   */
  public function getAcl(): AccessInterface
  {
    // Create access service
    if(\is_null($this->acl))
    {
      $this->component->createAccess();
      $this->acl = $this->component->getAccess();
    }

    return $this->acl;
  }

  /**
   * Method to save image from form data.
   *
   * @param   array  $data  The form data.
   *
   * @return  boolean  True on success, False on error.
   *
   * @since   4.0.0
   */
  public function save($data)
  {
    $table = $this->getTable();
    $key   = $table->getKeyName();
    $pk    = (isset($data[$key])) ? $data[$key] : (int) $this->getState($this->getName() . '.id');

    // Change language to 'All' if multilangugae is not enabled
    if(!Multilanguage::isEnabled())
    {
      $data['language'] = '*';
    }

    if($pk > 0)
    {
      $table->load($pk);

      // Check if the state was changed
      if(isset($data['published']) && $table->published != $data['published'])
      {
        if(!$this->getAcl()->checkACL('core.edit.state', $this->type, $table->id))
        {
          // We are not allowed to change the published state
          $this->component->addWarning(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));
          $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), 'error', 'jerror');
          $data['published'] = $table->published;
        }
      }
    }

    return parent::save($data);
  }

  /**
   * Method override to check-in a record or an array of record
   *
   * @param   mixed  $pks  The ID of the primary key or an array of IDs
   *
   * @return  integer|boolean  Boolean false if there is an error, otherwise the count of records checked in.
   *
   * @since   4.0.0
   */
  public function checkin($pks = [])
  {
    $pks   = (array) $pks;
    $table = $this->getTable();
    $count = 0;

    if(empty($pks))
    {
      $pks = [(int) $this->getState($this->getName() . '.id')];
    }

    $checkedOutField = $table->getColumnAlias('checked_out');

    // Check in all items.
    foreach($pks as $pk)
    {
        if($table->load($pk))
        {
          if($table->{$checkedOutField} > 0)
          {
            if(!$this->checkinOne($pk))
            {
              return false;
            }

            $count++;
          }
        }
        else
        {
          $this->component->setError($table->getError());
          $this->component->addLog($table->getError(), 'error', 'jerror');

          return false;
        }
    }

    return $count;
  }

  /**
   * Method to checkin a row.
   *
   * @param   integer  $pk  The numeric id of the primary key.
   *
   * @return  boolean  False on failure or error, true otherwise.
   *
   * @since   4.0.0
   */
  public function checkinOne($pk = null)
  {
    // Only attempt to check the row in if it exists.
    if($pk)
    {
      // Get an instance of the row to checkin.
      $table = $this->getTable();

      if(!$table->load($pk))
      {
        $this->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');

        return false;
      }

      // If there is no checked_out or checked_out_time field, just return true.
      if(!$table->hasField('checked_out') || !$table->hasField('checked_out_time'))
      {
        return true;
      }

      $checkedOutField = $table->getColumnAlias('checked_out');

      // Check if this is the user having previously checked out the row.
      if( $table->$checkedOutField > 0 && $table->$checkedOutField != $this->user->id &&
          !$this->user->authorise('core.manage', 'com_checkin')
        )
      {
        $this->component->setError(Text::_('JLIB_APPLICATION_ERROR_CHECKIN_USER_MISMATCH'));
        $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_CHECKIN_USER_MISMATCH'), 'error', 'jerror');

        return false;
      }

      // Attempt to check the row in.
      if(!$table->checkIn($pk))
      {
        $this->component->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');

        return false;
      }
    }

    return true;
  }

  /**
   * Method to initialize member variables used by batch methods
   * and other methods like saveorder()
   *
   * @return  void
   *
   * @since   4.0.0
   */
  public function initBatch()
  {
    // Store type (to avoid conflics with UCM)
    $type = $this->type;

    parent::initBatch();

    // Reset stored type (to avoid conflics with UCM)
    $this->type = $type;

    // Get current user
    $this->user = $this->component->getMVCFactory()->getIdentity();
  }

  /**
   * Method to check the validity of the category ID for batch copy and move
   *
   * @param   integer  $categoryId  The category ID to check
   *
   * @return  boolean
   *
   * @since   4.0.0
   */
  protected function checkCategoryId($categoryId)
  {
    // Check that the category exists
    if($categoryId)
    {
      $categoryTable = $this->component->getMVCFactory()->createTable('Category', 'administrator');

      if(!$categoryTable->load($categoryId))
      {
        if($error = $categoryTable->getError())
        {
          // Fatal error
          $this->component->setError($error);
          $this->component->addLog($error, 'error', 'jerror');

          return false;
        }


          $this->component->setError(Text::_('JLIB_APPLICATION_ERROR_BATCH_MOVE_CATEGORY_NOT_FOUND'));
          $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_BATCH_MOVE_CATEGORY_NOT_FOUND'), 'error', 'jerror');

          return false;
      }
    }

    if(empty($categoryId))
    {
      $this->component->setError(Text::_('JLIB_APPLICATION_ERROR_BATCH_MOVE_CATEGORY_NOT_FOUND'));
      $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_BATCH_MOVE_CATEGORY_NOT_FOUND'), 'error', 'jerror');

      return false;
    }

    // Check that the user has create permission for the component
    if(!$this->getAcl()->checkacl('create', 'category', 0, $categoryId, true))
    {
      $this->component->setError(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_CREATE'));
      $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_CREATE'), 'error', 'jerror');

      return false;
    }

    return true;
  }

  /**
   * Method to load component specific parameters into model state.
   *
   * @param   int   $id   ID of the content if needed (default: 0)
   *
   * @return  void
   * @since   4.0.0
   */
  protected function loadComponentParams(int $id = 0)
  {
    // Load the parameters.
    $params       = Factory::getApplication('com_joomgallery')->getParams();
    $params_array = $params->toArray();

    if(isset($params_array['item_id']))
    {
      $this->setState($this->type . '.id', $params_array['item_id']);
    }

    $this->setState('parameters.component', $params);

    // Load the configs from config service
    $id = ($id === 0) ? null : $id;

    $this->component->createConfig(_JOOM_OPTION . '.' . $this->type, $id, true);
    $configArray = $this->component->getConfig()->getProperties();
    $configs     = new Registry($configArray);

    $this->setState('parameters.configs', $configs);
  }

  /**
   * Prepare and sanitise the table prior to saving.
   *
   * @param   Table  $table  Table Object
   *
   * @return  void
   *
   * @since   4.0.0
   */
  protected function prepareTable($table)
  {
    return;
  }

  /**
   * Method to get the record form.
   *
   * @param   array    $data      An optional array of data for the form to interogate.
   * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
   *
   * @return  \JForm|boolean  A \JForm object on success, false on failure
   *
   * @since   4.0.0
   */
  public function getForm($data = [], $loadData = true)
  {
    // Get the form.
    $form = $this->loadForm($this->typeAlias, $this->type, ['control' => 'jform', 'load_data' => $loadData]);

    if(empty($form))
    {
      return false;
    }

    // On edit, we get ID from state, but on save, we use data from input
    $id = (int) $this->getState($this->type . '.id', $this->app->getInput()->getInt('id', null));

    // Object uses for checking edit state permission of item
    $record     = new \stdClass();
    $record->id = $id;

    // Modify the form based on Edit State access controls.
    if(!$this->canEditState($record))
    {
      // Disable fields for display.
      $form->setFieldAttribute('ordering', 'disabled', 'true');
      $form->setFieldAttribute('published', 'disabled', 'true');

      // Disable fields while saving.
      // The controller has already verified this is an article you can edit.
      $form->setFieldAttribute('ordering', 'filter', 'unset');
      $form->setFieldAttribute('published', 'filter', 'unset');
    }

    // Only component managers/admins and eligible current owners may transfer ownership.
    if(!$this->canChangeCreatedBy($id))
    {
      $form->setFieldAttribute('created_by', 'filter', 'unset');
    }

    return $form;
  }

  /**
   * Check whether the current user may select the owner of an item.
   *
   * @param   int  $id  Item id, or zero for a new item
   *
   * @return  bool
   *
   * @since   4.4.0
   */
  protected function canChangeCreatedBy(int $id = 0): bool
  {
    if($this->getAcl()->checkACL('core.manage', _JOOM_OPTION) && $this->acl->checkACL('core.admin', _JOOM_OPTION))
    {
      return true;
    }

    if($id <= 0 || !\in_array($this->type, ['image', 'category', 'collection'], true))
    {
      return false;
    }

    $table = $this->getTable();

    return $table->load($id) && (int) $table->created_by === (int) $this->user->id;
  }

  /**
   * Allows preprocessing of the JForm object.
   *
   * @param   Form    $form   The form object
   * @param   array   $data   The data to be merged into the form object
   * @param   string  $group  The plugin group to be executed
   *
   * @return  void
   *
   * @since   4.0.0
   */
  protected function preprocessForm(Form $form, $data, $group = 'joomgallery')
  {
    if(!Multilanguage::isEnabled())
    {
      $form->setFieldAttribute('language', 'type', 'hidden');
      $form->setFieldAttribute('language', 'default', '*');
    }

    parent::preprocessForm($form, $data, $group);
  }

  /**
   * Set or update associations.
   *
   * @param   Table  &$table        Table object (with reference)
   * @param   array  $associations  List of associated ids
   *
   * @return  void
   *
   * @since   4.0.0
   */
  /**
   * Check ACL and checkout state for all records associated with the given table row.
   *
   * This method only performs the preflight check. It does not change any record.
   *
   * @param   Table   $table      The source table row.
   * @param   string  $field      The field that is going to be synchronized.
   * @param   string  $configKey  The configuration key controlling synchronization.
   *
   * @return  boolean  True if every associated record can be changed.
   *
   * @since   4.5.0
   */
  protected function checkAssociatedFieldPermissions($table, $field, $configKey = 'jg_link_associated_images', $enqueueWarning = true)
  {
    // The component config is created lazily and may not exist yet.
    $this->component->createConfig();

    if(!$this->component->getConfig()->get($configKey, 1)
      || !$this->associationsContext
      || !Associations::isEnabled())
    {
      return true;
    }

    $allowedFields = ['published', 'hidden', 'access', 'featured', 'approved'];

    if(!\in_array($field, $allowedFields, true) || !$table->hasField($field))
    {
      return true;
    }

    $db  = $this->getDatabase();
    $key = $table->getKeyName();
    $id  = (int) $table->$key;

    $query = $db->getQuery(true)
      ->select($db->quoteName('key'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('id') . ' = :id')
      ->bind(':context', $this->associationsContext)
      ->bind(':id', $id, ParameterType::INTEGER);

    $db->setQuery($query);
    $associationKey = $db->loadResult();

    // A record without an association is a normal single-language record.
    if(!$associationKey)
    {
      return true;
    }

    $query = $db->getQuery(true)
      ->select($db->quoteName('id'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('key') . ' = :key')
      ->bind(':context', $this->associationsContext)
      ->bind(':key', $associationKey);

    $db->setQuery($query);
    $ids    = array_unique(array_map('intval', (array) $db->loadColumn()));
    $userId = (int) $this->user->id;

    foreach($ids as $associatedId)
    {
      if($associatedId === $id)
      {
        continue;
      }

      $associatedTable = $this->getTable();
      $associatedTable->reset();

      if(!$associatedTable->load($associatedId))
      {
        $this->component->setError($associatedTable->getError());

        return false;
      }

      $allowed = false;

      if(\in_array($field, ['published', 'featured', 'approved'], true))
      {
        // Categories are checked against their own category asset, exactly as in
        // the category list. Images remain parent-dependent and use canEditState().
        if($this->type === 'category')
        {
        $allowed = $this->getAcl()->checkACL(
            'editstate',
            _JOOM_OPTION . '.category.' . (int) $associatedTable->$key
        );
        }
        else
        {
          $allowed = $this->canEditState($associatedTable);
        }
      }
      else
      {
        $type      = $this->type;
        $parentId  = 0;
        $useParent = false;

        if(\is_object($type))
        {
          list($option, $type) = explode('.', $type->type_alias, 2);
        }

        if(\in_array($type, $this->getAcl()->get('parent_dependent_types')) && isset($associatedTable->catid))
        {
          $parentId  = (int) $associatedTable->catid;
          $useParent = true;
        }

        $allowed = $this->getAcl()->checkACL('edit', $type, (int) $associatedTable->$key, $parentId, $useParent);
      }

      if(!$allowed)
      {
        $message = Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED');

        // Save forms report the model error themselves; list actions need an
        // explicit component warning because they do not use the save pipeline.
        if($enqueueWarning)
        {
          $this->component->addWarning($message);
        }

        $this->setError($message);
        $this->component->addLog($message, 'warning', 'jerror');

        return false;
      }

      if($associatedTable->hasField('checked_out')
        && $associatedTable->checked_out
        && (int) $associatedTable->checked_out !== $userId)
      {
        $message = Text::_('JLIB_APPLICATION_ERROR_CHECKIN_USER_MISMATCH');

        // Save forms report the model error themselves; list actions need an
        // explicit component warning because they do not use the save pipeline.
        if($enqueueWarning)
        {
          $this->component->addWarning($message);
        }

        $this->setError($message);
        $this->component->addLog($message, 'warning', 'jerror');

        return false;
      }
    }

    return true;
  }

  protected function syncAssociatedField($table, $field, $value, $configKey = 'jg_link_associated_images')
  {
    // The component config is lazy-loaded. This method can be reached on save/state paths
    // where no earlier code has initialized it.
    $this->component->createConfig();

    if(!$this->component->getConfig()->get($configKey, 1)
      || !$this->associationsContext
      || !Associations::isEnabled())
    {
      return;
    }

    $allowedFields = ['published', 'hidden', 'access', 'featured', 'approved'];

    if(!\in_array($field, $allowedFields, true) || !$table->hasField($field))
    {
      return;
    }

    $db  = $this->getDatabase();
    $key = $table->getKeyName();
    $id  = (int) $table->$key;

    $query = $db->getQuery(true)
      ->select($db->quoteName('key'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('id') . ' = :id')
      ->bind(':context', $this->associationsContext)
      ->bind(':id', $id, ParameterType::INTEGER);

    $db->setQuery($query);
    $associationKey = $db->loadResult();

    if(!$associationKey)
    {
      return;
    }

    $query = $db->getQuery(true)
      ->select($db->quoteName('id'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('key') . ' = :key')
      ->bind(':context', $this->associationsContext)
      ->bind(':key', $associationKey);

    $db->setQuery($query);
    $ids = $db->loadColumn();

    if(!$ids)
    {
      return;
    }

    $value = (int) $value;

    $query = $db->getQuery(true)
      ->update($db->quoteName($table->getTableName()))
      ->set($db->quoteName($field) . ' = :value')
      ->whereIn($db->quoteName($key), array_map('intval', $ids))
      ->bind(':value', $value, ParameterType::INTEGER);

    $db->setQuery($query);
    $db->execute();
  }

  /**
   * Load and validate the language association map of an existing record.
   *
   * @param   int  $sourceId  ID of the source record
   *
   * @return  array|false  Association map or false if invalid
   *
   * @since   4.5.0
   */
  protected function getAssociationMap(int $sourceId)
  {
    if($sourceId <= 0 || !$this->associationsContext)
    {
      $this->setError(Text::_('JLIB_APPLICATION_ERROR_INVALID_DATA'));

      return false;
    }

    $db = $this->getDatabase();

    // Get the association key of the source record.
    $query = $db->getQuery(true)
      ->select($db->quoteName('key'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('id') . ' = :sourceId')
      ->bind(':context', $this->associationsContext)
      ->bind(':sourceId', $sourceId, ParameterType::INTEGER);

    $db->setQuery($query);
    $associationKey = $db->loadResult();

    // Always include the source record itself.
    $associatedIds = [$sourceId];

    // Load all members of the existing association group.
    if($associationKey !== null)
    {
      $query = $db->getQuery(true)
        ->select($db->quoteName('id'))
        ->from($db->quoteName('#__associations'))
        ->where($db->quoteName('context') . ' = :context')
        ->where($db->quoteName('key') . ' = :associationKey')
        ->bind(':context', $this->associationsContext)
        ->bind(':associationKey', $associationKey);

      $db->setQuery($query);

    $associatedIds = array_unique(
        array_merge(
            $associatedIds,
            array_map('intval', $db->loadColumn())
        )
    );
    }

    // Build the language-to-ID mapping and validate every member.
    $associations = [];

    foreach($associatedIds as $associatedId)
    {
      $associatedTable = $this->getTable();
      $associatedTable->reset();

      if(!$associatedTable->load($associatedId))
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_RECORD_INVALID'));

        return false;
      }

      $language = (string) $associatedTable->language;

      if($language === '' || $language === '*')
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_RECORD_INVALID'));

        return false;
      }

      if(isset($associations[$language]))
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_DUPLICATE'));

        return false;
      }

      $associations[$language] = (int) $associatedId;
    }

    return $associations;
  }


  /**
   * Remove a record from its language association group.
   *
   * @param   int  $recordId  ID of the record to remove
   *
   * @return  bool  True on success, false on failure
   *
   * @since   4.5.0
   */
  public function removeAssociationMember(int $recordId): bool
  {
    if($recordId <= 0 || !$this->associationsContext || !Associations::isEnabled())
    {
      return true;
    }

    $db = $this->getDatabase();

    try
    {
      $query = $db->getQuery(true)
        ->select($db->quoteName('key'))
        ->from($db->quoteName('#__associations'))
        ->where($db->quoteName('context') . ' = :context')
        ->where($db->quoteName('id') . ' = :recordId')
        ->bind(':context', $this->associationsContext)
        ->bind(':recordId', $recordId, ParameterType::INTEGER);

      $db->setQuery($query);
      $associationKey = $db->loadResult();

      if($associationKey === null)
      {
        return true;
      }

      $query = $db->getQuery(true)
        ->select($db->quoteName('id'))
        ->from($db->quoteName('#__associations'))
        ->where($db->quoteName('context') . ' = :context')
        ->where($db->quoteName('key') . ' = :associationKey')
        ->bind(':context', $this->associationsContext)
        ->bind(':associationKey', $associationKey);

      $db->setQuery($query);
      $associatedIds = array_map('intval', (array) $db->loadColumn());

      $query = $db->getQuery(true)
        ->delete($db->quoteName('#__associations'))
        ->where($db->quoteName('context') . ' = :context')
        ->where($db->quoteName('key') . ' = :associationKey')
        ->bind(':context', $this->associationsContext)
        ->bind(':associationKey', $associationKey);

      if(\count($associatedIds) > 2)
      {
        $query->where($db->quoteName('id') . ' = :recordId')
          ->bind(':recordId', $recordId, ParameterType::INTEGER);
      }

      $db->setQuery($query);
      $db->execute();

      return true;
    }
    catch(\Throwable $exception)
    {
      $this->setError($exception->getMessage());

      return false;
    }
  }


  protected function createAssociations(
      Table &$table,
      array $associations,
      bool $transactionManagedExternally = false
  ) {
    $db  = $this->getDatabase();
    $key = $table->getKeyName();
    $id  = (int) $table->$key;

    // A language-neutral record cannot be part of a language association.
    if($table->language === '*')
    {
      if($associations)
      {
        $message = Text::_(strtoupper($this->option) . '_ERROR_ALL_LANGUAGE_ASSOCIATED');
        $this->setError($message);
        $this->component->addLog($message, 'warning', 'jerror');

        return false;
      }

      return true;
    }

    // Validate the complete submitted mapping before touching existing associations.
    $validated = [];
    $seenIds   = [];

    foreach($associations as $language => $associatedId)
    {
      if($associatedId === '')
      {
        continue;
      }

      if(!\is_string($language) || $language === '' || $language === '*'
        || (!\is_int($associatedId) && !\is_string($associatedId))
        || !preg_match('/^(0|[1-9][0-9]*)$/', (string) $associatedId))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_INVALID_DATA'));

        return false;
      }

      $associatedId = (int) $associatedId;

      if($associatedId === 0)
      {
        continue;
      }

      if(isset($seenIds[$associatedId]) || isset($validated[$language]))
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_DUPLICATE'));

        return false;
      }

      $associatedTable = $this->getTable();
      $associatedTable->reset();

      if(!$associatedTable->load($associatedId)
        || (string) $associatedTable->language !== (string) $language
        || $associatedTable->language === '*')
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_RECORD_INVALID'));

        return false;
      }

      // Use the same type-specific ACL parent rules established by the existing
      // language-variant implementation: image.catid and category.parent_id.
      if($this->type === 'image')
      {
        $allowed = $this->getAcl()->checkACL(
            'edit',
            'image',
            (int) $associatedTable->$key,
            (int) $associatedTable->catid,
            true
        );
      }
      elseif($this->type === 'category')
      {
        $allowed = $this->getAcl()->checkACL(
            'edit',
            'category',
            (int) $associatedTable->$key,
            (int) $associatedTable->parent_id,
            true
        );
      }
      else
      {
        $allowed = false;
      }

      if(!$allowed)
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDIT_NOT_PERMITTED'));

        return false;
      }

      $validated[$language]   = $associatedId;
      $seenIds[$associatedId] = true;
    }

    // The current record is part of the resulting group when it is language-specific.
    if($table->language !== '*')
    {
      if(isset($validated[$table->language]) && $validated[$table->language] !== $id)
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_LANGUAGE_CONFLICT'));

        return false;
      }

      $validated[$table->language] = $id;
    }

    // Existing members may be reused only when they all belong to the current
    // record's group (or, for a new variant, to one common source group).
    $query = $db->getQuery(true)
      ->select($db->quoteName('key'))
      ->from($db->quoteName('#__associations'))
      ->where($db->quoteName('context') . ' = :context')
      ->where($db->quoteName('id') . ' = :id')
      ->bind(':context', $this->associationsContext)
      ->bind(':id', $id, ParameterType::INTEGER);
    $db->setQuery($query);
    $oldKey = $db->loadResult();

    $existingKeys = [];

    foreach($validated as $associatedId)
    {
      $query = $db->getQuery(true)
        ->select($db->quoteName('key'))
        ->from($db->quoteName('#__associations'))
        ->where($db->quoteName('context') . ' = :context')
        ->where($db->quoteName('id') . ' = :id')
        ->bind(':context', $this->associationsContext)
        ->bind(':id', $associatedId, ParameterType::INTEGER);
      $db->setQuery($query);
      $existingKey = $db->loadResult();

      if($existingKey !== null)
      {
        $existingKeys[$existingKey] = true;
      }
    }

    $canMergeGroups = false;

    if(\count($existingKeys) === 2)
    {
      $groupSizes = [];

      foreach(array_keys($existingKeys) as $existingKey)
      {
        $query = $db->getQuery(true)
          ->select('COUNT(*)')
          ->from($db->quoteName('#__associations'))
          ->where($db->quoteName('context') . ' = :context')
          ->where($db->quoteName('key') . ' = :existingKey')
          ->bind(':context', $this->associationsContext)
          ->bind(':existingKey', $existingKey);

        $db->setQuery($query);
        $groupSizes[] = (int) $db->loadResult();
      }

      $canMergeGroups = \in_array(1, $groupSizes, true);
    }

    if(\count($existingKeys) > 1 && !$canMergeGroups)
    {
      if($oldKey === null)
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_MERGE_GROUPS'));
      }
      else
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_CONFLICTING_GROUPS'));
      }

      return false;
    }

    if($existingKeys && $oldKey !== null && !isset($existingKeys[$oldKey]) && !$canMergeGroups)
    {
      $this->setError(Text::_('COM_JOOMGALLERY_ERROR_ASSOCIATION_CONFLICTING_GROUPS'));

      return false;
    }

    // All validation is complete. Only now replace the old group and submitted members.
    if(!$transactionManagedExternally)
    {
      $db->transactionStart();
    }

    try
    {
      if($validated || $oldKey !== null)
      {
        $query = $db->getQuery(true)
          ->delete($db->quoteName('#__associations'))
          ->where($db->quoteName('context') . ' = :context')
          ->bind(':context', $this->associationsContext);

        $where = [];

        if($validated)
        {
          $where[] = $db->quoteName('id') . ' IN ('
            . implode(',', $query->bindArray(array_values($validated))) . ')';
        }

        if($oldKey !== null)
        {
          $where[] = $db->quoteName('key') . ' = :oldKey';
          $query->bind(':oldKey', $oldKey);
        }

        $query->extendWhere('AND', $where, 'OR');
        $db->setQuery($query);
        $db->execute();
      }

      if(\count($validated) > 1)
      {
        ksort($validated);
        $newKey = md5(json_encode($validated));
        $query  = $db->getQuery(true)
          ->insert($db->quoteName('#__associations'))
        ->columns(
            [
              $db->quoteName('id'),
              $db->quoteName('context'),
              $db->quoteName('key'),
            ]
        );

        foreach($validated as $associatedId)
        {
        $query->values(
            implode(
                ',',
                $query->bindArray(
                    [$associatedId, $this->associationsContext, $newKey],
                    [ParameterType::INTEGER, ParameterType::STRING, ParameterType::STRING]
                )
            )
        );
        }

        $db->setQuery($query);
        $db->execute();
      }

      if(!$transactionManagedExternally)
      {
        $db->transactionCommit();
      }
    }
    catch(\Throwable $exception)
    {
      if(!$transactionManagedExternally)
      {
        $db->transactionRollback();
      }

      $this->setError($exception->getMessage());

      return false;
    }

    return true;
  }

  /**
   * Clean the cache
   *
   * @param   string  $group  The cache group
   *
   * @return  void
   *
   * @since   4.0.0
   */
  protected function cleanCache($group = null)
  {
    return parent::cleanCache($this->typeAlias);
  }

  /**
   * Authorize an update using the stored record, including its owner and category.
   */
  public function canEdit($record): bool
  {
    $id = (int) ($record->id ?? 0);

    if($id <= 0 || !\in_array($this->type, ['image', 'category'], true)
      || ($this->type === 'category' && $id === 1))
    {
      return false;
    }

    return $this->type === 'image'
      ? $this->getAcl()->checkACL('edit', 'image', $id, (int) $record->catid, true)
      : $this->getAcl()->checkACL('edit', 'category', $id);
  }

  /**
   * Authorize creation in a loaded destination category.
   */
  public function canCreate($parent): bool
  {
    $parentId = (int) ($parent->id ?? 0);

    if($parentId <= 0 || !\in_array($this->type, ['image', 'category'], true))
    {
      return false;
    }

    return $this->type === 'image'
      ? $this->getAcl()->checkACL('core.create', 'image', 0, $parentId, true)
      : $this->getAcl()->checkACL('add', 'category', 0, $parentId, true);
  }

  /**
   * Copying requires create permission in the source and destination scopes, not edit.
   */
  public function canCopy($record, $destination): bool
  {
    if(empty($record->id) || ($this->type === 'category' && (int) $record->id === 1))
    {
      return false;
    }

    $parentId = $this->type === 'image' ? (int) $record->catid : (int) $record->parent_id;
    $parent   = $parentId > 0 ? JoomHelper::getRecord('category', $parentId) : false;

    return $this->canCreate($parent) && $this->canCreate($destination);
  }

  /**
   * Method to test whether a record can be deleted.
   *
   * @param   object  $record  A record object.
   *
   * @return  boolean  True if allowed to delete the record. Defaults to the permission for the component.
   *
   * @since   4.0.0
   */
  protected function canDelete($record)
  {
    $id         = $record->id;
    $parent_id  = 0;
    $use_parent = false;
    $type       = $this->type;

    if(\is_object($this->type))
    {
      list($option, $type) = explode('.', $this->type->type_alias, 2);
    }

    if(\in_array($type, $this->getAcl()->get('parent_dependent_types')) && isset($record->catid))
    {
      // We have a parent dependent content type, so parent_id is needed
      $parent_id  = $record->catid;
      $use_parent = true;
    }

    return $this->getAcl()->checkACL('delete', $type, $id, $parent_id, $use_parent);
  }

  /**
   * Method to test whether a record can have its state changed.
   *
   * @param   object  $record  A record object.
   *
   * @return  boolean  True if allowed to change the state of the record. Defaults to the permission for the component.
   *
   * @since   4.0.0
   */
  protected function canEditState($record)
  {
    $id         = $record->id;
    $parent_id  = 0;
    $use_parent = false;
    $type       = $this->type;

    if(\is_object($this->type))
    {
      list($option, $type) = explode('.', $this->type->type_alias, 2);
    }

    if(\in_array($type, $this->getAcl()->get('parent_dependent_types')) && $record->id > 0)
    {
      // We have a parent dependent content type, so parent_id is needed
      $parent_id  = isset($record->catid) ? $record->catid : JoomHelper::getParent($type, $record->id);
      $use_parent = true;
    }

    return $this->getAcl()->checkACL('editstate', $type, $id, $parent_id, $use_parent);
  }

  /**
   * Method to load and return a table object.
   *
   * @param   string  $name    The name of the view
   * @param   string  $prefix  The class prefix. Optional.
   * @param   array   $config  Configuration settings to pass to Table::getInstance
   *
   * @return  Table|boolean  Table object or boolean false if failed
   *
   * @since   4.0.0
   */
  protected function _createTable($name, $prefix = 'Table', $config = [])
  {
    $table = parent::_createTable($name, $prefix, $config);

    if($table instanceof CurrentUserInterface)
    {
      $table->setCurrentUser($this->component->getMVCFactory()->getIdentity());
    }

    return $table;
  }

  /**
   * Returns a property of the object or the default value if the property is not set.
   *
   * @param   string  $property  The name of the property.
   * @param   mixed   $default   The default value.
   *
   * @return  mixed    The value of the property.
   *
   * @since   4.1.0
   */
  public function get($property, $default = null)
  {
    if(isset($this->$property))
    {
      return $this->$property;
    }

    return $default;
  }
}
