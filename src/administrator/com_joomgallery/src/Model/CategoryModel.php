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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Utilities\ArrayHelper;

/**
 * Category model.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class CategoryModel extends JoomAdminModel
{
  /**
   * Item type
   *
   * @access  protected
   * @var     string
   */
  protected $type = 'category';

  protected $associationsContext = 'com_joomgallery.category';

  /**
   * True if a password is set
   *
   * @access  protected
   * @var     bool
   */
  protected $is_password = true;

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
    $form = $this->loadForm($this->typeAlias, 'category', ['control' => 'jform', 'load_data' => $loadData]);

    if(empty($form))
    {
      return false;
    }

    // On edit, we get ID from state, but on save, we use data from input
    $id = (int) $this->getState('category.id', $this->app->getInput()->getInt('id', 0));

    // Object uses for checking edit state permission of image
    $record     = new \stdClass();
    $record->id = $id;

    // Apply filter to exclude child categories
    $children = $form->getFieldAttribute('parent_id', 'children', 'true');
    $children = filter_var($children, FILTER_VALIDATE_BOOLEAN);

    if(!$children)
    {
      $form->setFieldAttribute('parent_id', 'exclude', $id);
    }

    // Apply filter for current category on thumbnail field
    $form->setFieldAttribute('thumbnail', 'categories', (string) $id);

    // Disable remove password field if no password is set
    if(!$this->is_password)
    {
      $form->setFieldAttribute('rm_password', 'disabled', 'true');
      $form->setFieldAttribute('rm_password', 'filter', 'unset');
      $form->setFieldAttribute('rm_password', 'hidden', 'true');
      $form->setFieldAttribute('rm_password', 'class', 'hidden');

      $form->setFieldAttribute('password', 'lock', 'false');
    }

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

    // Only component managers/admins and the current owner may transfer ownership.
    if(!$this->canChangeCreatedBy($id))
    {
      $form->setFieldAttribute('created_by', 'filter', 'unset');
    }

    $forcedLanguage = $this->app->getInput()->getString('forcedLanguage', '');
    $originId       = $this->app->getInput()->getInt('origin_id', 0);

    if($forcedLanguage !== '' && $originId > 0)
    {
      $form->setFieldAttribute('language', 'disabled', 'true');
      $form->setValue('language', null, $forcedLanguage);

      $sourceTable = $this->getTable();

      if($sourceTable->load($originId))
      {
        if((int) $sourceTable->parent_id > 1)
        {
        $parentAssociations = Associations::getAssociations(
            'com_joomgallery',
            '#__joomgallery_categories',
            'com_joomgallery.category',
            (int) $sourceTable->parent_id,
            'id',
            '',
            ''
        );

          if(isset($parentAssociations[$forcedLanguage]))
          {
            $form->setValue('parent_id', null, (int) $parentAssociations[$forcedLanguage]->id);
          }
        }
        else
        {
          $form->setValue('parent_id', null, 1);
        }
      }
    }

    return $form;
  }

  /**
   * Method to get the data that should be injected in the form.
   *
   * @return  mixed  The data for the form.
   *
   * @since   4.0.0
   */
  protected function loadFormData()
  {
    // Check the session for previously entered form data.
    $data = Factory::getApplication()->getUserState(_JOOM_OPTION . '.edit.category.data', []);

    if(empty($data))
    {
      if($this->item === null)
      {
        $this->item = $this->getItem();
      }

      $data = $this->item;

      // Support for password field
      $this->is_password = false;

      if(!empty($data->password))
      {
        $this->is_password = true;
      }

      $data->password = '';

      // Support for multiple or not foreign key field: robots
      $array = [];

      foreach((array) $data->robots as $value)
      {
        if(!\is_array($value))
        {
          $array[] = $value;
        }
      }

      if(!empty($array))
      {
        $data->robots = $array;
      }
    }

    return $data;
  }

  /**
   * Does the category has a password in the database.
   * Attention: $data->password variable may be already overwritten to ''.
   * @return bool true when password was set on loadFormData ()
   *
   * @since  4.2
   */
  public function hasPassword(): bool
  {
    return $this->is_password;
  }

    /**
     * Method to get a single record.
     *
     * @param   integer  $pk  The id of the primary key.
     *
     * @return  Object|boolean Object on success, false on failure.
     *
     * @since   4.0.0
     */
    public function getItem($pk = null)
    {
    if($this->item === null)
    {
      $this->item = false;

      if(empty($pk))
      {
        $pk = $this->getState('category.id');
      }

      if($this->item = parent::getItem($pk))
      {
        if($this->associationsContext && Associations::isEnabled() && !empty($this->item->id))
        {
        $associations = Associations::getAssociations(
            'com_joomgallery',
            '#__joomgallery_categories',
            'com_joomgallery.category',
            $this->item->id,
            'id',
            '',
            ''
        );

          $this->item->associations = [];

          foreach($associations as $language => $association)
          {
            $this->item->associations[$language] = $association->id;
          }
        }

        if(isset($this->item->params))
        {
          $this->item->params = json_encode($this->item->params);
        }

        // Do any processing on fields here if needed
      }
    }

    return $this->item;
    }

  /**
   * Method to delete one or more categories.
   *
   * @param   array  &$pks  An array of record primary keys.
   *
   * @return  boolean  True if successful, false if an error occurs.
   *
   * @since   4.0.0
   */
  public function delete(&$pks)
  {
    $pks   = ArrayHelper::toInteger((array) $pks);
    $table = $this->getTable();

    // Check if the deletion is forced
    $force_delete = Factory::getApplication()->input->get('del_force', false, 'BOOL');

    // Include the plugins for the delete events.
    PluginHelper::importPlugin($this->events_map['delete']);

    // Iterate the items to delete each one.
    foreach($pks as $i => $pk)
    {
      if($table->load($pk))
      {
        if($this->canDelete($table))
        {
          $context = $this->option . '.' . $this->name;

          // Trigger the before delete event.
          $result = Factory::getApplication()->triggerEvent($this->event_before_delete, [$context, $table]);

          if(\in_array(false, $result, true))
          {
            $this->component->addLog($table->getError(), 'error', 'jerror');

            return false;
          }

          // Create file manager service
          $manager = JoomHelper::getService('FileManager', [$table->id]);

          // Delete corresponding folders
          if(!$manager->deleteCategory($table, $force_delete))
          {
            $this->component->addLog($this->component->getDebug(true) . '; Category ID: ' . $pk, 'error', 'jerror');

            return false;
          }

          // Start transaction for deleting the category and its association.
          $db = $this->getDatabase();
          $db->transactionStart();

          try
          {
            // Remove the category from its language association group.
            if(!$this->removeAssociationMember((int) $pk))
            {
              $db->transactionRollback();

              return false;
            }

            if(!$table->delete($pk))
            {
              $db->transactionRollback();
              $this->setError($table->getError());

              return false;
            }

            $db->transactionCommit();
          }
          catch(\Throwable $exception)
          {
            $db->transactionRollback();
            $this->setError($exception->getMessage());

            return false;
          }

          // Trigger the after delete event.
          Factory::getApplication()->triggerEvent($this->event_after_delete, [$context, $table]);
        }
        else
        {
          // Prune items that you can't change.
          unset($pks[$i]);
          $error = $this->getError();

          if($error)
          {
            $this->component->addLog($error, 'warning', 'jerror');

            return false;
          }

          $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'), 'warning', 'jerror');

          return false;
        }
      }
      else
      {
        $this->component->addLog($table->getError(), 'error', 'jerror');

        return false;
      }
    }

    // Output messages
    if(\count($this->component->getWarning()) > 1)
    {
      $this->component->printWarning();
    }

    // Output debug data
    if(\count($this->component->getDebug()) > 1)
    {
      $this->component->printDebug();
    }

    // Clear the component's cache
    $this->cleanCache();

    return true;
  }

  /**
   * Method to save the form data.
   *
   * @param   array   $data  The form data.
   *
   * @return  boolean  True on success, False on error.
   *
   * @since   4.0.0
   */
  public function save($data)
  {
    $table          = $this->getTable();
    $context        = $this->option . '.' . $this->name;
    $app            = Factory::getApplication();
    $isNew          = true;
    $catMoved       = false;
    $isCopy         = false;
    $aliasChanged   = false;
    $hasChildren    = false;
    $hasImages      = false;
    $adapterChanged = false;

    $key = $table->getKeyName();
    $pk  = (isset($data[$key])) ? $data[$key] : (int) $this->getState($this->getName() . '.id');

    // A copy is always a new record, authorized with create permission.
    $taskParts = explode('.', (string) $app->input->get('task', '', 'cmd'));
    $isCopy    = end($taskParts) === 'save2copy';
    $sourceId  = $isCopy ? $app->input->getInt('origin_id', 0) : 0;

    $destinationId = (int) ($data['parent_id'] ?? 0);
    $destination   = $destinationId > 0 ? JoomHelper::getRecord('category', $destinationId) : false;
    $allowed       = false;

    if($isCopy && (int) $pk === 0 && $sourceId > 0)
    {
      $source  = $this->getTable();
      $allowed = $source->load($sourceId) && $this->canCopy($source, $destination);
    }
    elseif(!$isCopy && (int) $pk === 0)
    {
      $allowed = $this->canCreate($destination);
    }
    elseif(!$isCopy && (int) $pk > 0 && $table->load($pk))
    {
      $allowed = $this->canEdit($table)
        && ((int) $table->parent_id === $destinationId || $this->canCreate($destination));
    }

    if(!$allowed)
    {
      $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_NOT_PERMITTED'));

      return false;
    }

    // Create tags
    if(\array_key_exists('tags', $data) && \is_array($data['tags']) && \count($data['tags']) > 0)
    {
      $table->newTags = $data['tags'];
    }

    // Password
    if(isset($data['rm_password']) && $data['rm_password'] == true)
    {
      $table->rm_pw = true;
    }
    elseif(isset($data['password']) && !empty($data['password']))
    {
      $table->new_pw = $data['password'];
    }
    unset($data['rm_password'], $data['password']);


    // Create a translated category variant from the source category.
    $sourceId             = $app->input->getInt('origin_id', 0);
    $forcedLanguage       = $app->input->getString('forcedLanguage', '');
    $isLanguageVariant    = $sourceId > 0 && $forcedLanguage !== '';
    $preparedAssociations = [];

    if($isLanguageVariant)
    {
      $sourceTable = $this->getTable();

      // The target must be an enabled content language.
      $contentLanguages = \Joomla\CMS\Language\LanguageHelper::getContentLanguages(false, false, null, 'ordering', 'asc');
      $enabledLanguages = array_map(static fn($language) => $language->lang_code, $contentLanguages);

      if(!\in_array($forcedLanguage, $enabledLanguages, true))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_ACCESS_DENIED'));

        return false;
      }

      // Load and validate the source before preparing any variant data.
      if(!$sourceTable->load($sourceId)
        || empty($sourceTable->language)
        || $sourceTable->language === '*'
        || $sourceTable->language === $forcedLanguage)
      {
        $this->setError(Text::_('COM_JOOMGALLERY_ERROR_DELETE_CATEGORY_VARIANT'));

        return false;
      }

      // A variant may only be created from a source category the user may edit/use.
      if(!$this->getAcl()->checkACL('edit', 'category', (int) $sourceTable->id, (int) $sourceTable->parent_id, true))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_ACCESS_DENIED'));

        return false;
      }

      // Load and validate the existing association group.
      if($this->associationsContext && Associations::isEnabled())
      {
        $preparedAssociations = $this->getAssociationMap((int) $sourceTable->id);

        if($preparedAssociations === false)
        {
          return false;
        }

        // Do not create a second association for the requested language.
        if(isset($preparedAssociations[$forcedLanguage]))
        {
          $this->setError(Text::_('COM_JOOMGALLERY_ERROR_DELETE_CATEGORY_VARIANT'));

          return false;
        }
      }

      $targetParentId = 1;

      if((int) $sourceTable->parent_id > 1)
      {
        $parentAssociations = Associations::getAssociations(
            'com_joomgallery',
            '#__joomgallery_categories',
            'com_joomgallery.category',
            (int) $sourceTable->parent_id,
            'id',
            '',
            ''
        );

        if(!isset($parentAssociations[$forcedLanguage]))
        {
          $this->setError(Text::_('COM_JOOMGALLERY_ERROR_CATEGORY_VARIANT_PARENT'));

          return false;
        }

        $targetParentId = (int) $parentAssociations[$forcedLanguage]->id;
      }

      // Check that the user may create a category below the resolved target parent.
      if(!$this->getAcl()->checkACL('create', 'category', 0, $targetParentId, true))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_BATCH_CANNOT_CREATE'));

        return false;
      }

      $data['published'] = (int) $sourceTable->published;
      $data['id']        = 0;
      $data['language']  = $forcedLanguage;
      $data['parent_id'] = $targetParentId;
    }

    // Change language to 'All' if multilangugae is not enabled.
    if(!Multilanguage::isEnabled())
    {
      $data['language'] = '*';
    }

    // Include the plugins for the save events.
    PluginHelper::importPlugin($this->events_map['save']);

    // Track the transaction used for creating a language variant.
    $transactionStarted = false;
    $db                 = $this->getDatabase();

    $rollbackTransaction = function () use (
        $db,
        &$transactionStarted
    ) {
      if($transactionStarted)
      {
        $db->transactionRollback();
        $transactionStarted = false;
      }
    };

    // Track folders created during category saving.
    $createdCategoryFolders = [];

    // Remove only folders created during this save operation.
    $rollbackCategoryFolders = function () use (&$createdCategoryFolders) {
      try
      {
        $filesystem = $this->component->getFilesystem();

        foreach(array_reverse($createdCategoryFolders) as $folderPath)
        {
          try
          {
            $filesystem->delete($folderPath);
          }
          catch(\Throwable $e)
          {
            $this->component->addLog(
                'Could not remove category folder during rollback: '
                . $folderPath . '. ' . $e->getMessage(),
                'error',
                'jerror'
            );
          }
        }
      }
      catch(\Throwable $e)
      {
        $this->component->addLog(
            'Could not access filesystem during category rollback: ' . $e->getMessage(),
            'error',
            'jerror'
        );
      }

      $createdCategoryFolders = [];
    };

    // Allow an exception to be thrown.
    try
    {
      // Load the row if saving an existing record.
      if($pk > 0)
      {
        $table->load($pk);
        $oldPublished = (int) $table->published;
        $oldHidden    = (int) $table->hidden;
        $oldAccess    = (int) $table->access;
        $isNew        = false;
        // The stored row was loaded and authorized before any save side effects.
        $isNew = false;

        // Check if the parent category was changed
        if($table->parent_id != $data['parent_id'])
        {
          $catMoved = true;
        }

        // Check if the alias was changed
        if($table->alias != $data['alias'])
        {
          $aliasChanged = true;
        }

        // Check if the state was changed
        if($table->published != $data['published'])
        {
          if(!$this->getAcl()->checkACL('core.edit.state', _JOOM_OPTION . '.category.' . $table->id))
          {
              // We are not allowed to change the published state
              $this->component->addWarning(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));
              $this->component->addLog(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'), 'warning', 'jerror');
              $data['published'] = $table->published;
          }
        }

          // Preflight all associated categories before storing any changed field.
        // This keeps the save operation all-or-nothing when one language variant
        // cannot be edited by the current user.
        $associatedFields = [
          'published' => $oldPublished,
          'hidden'    => $oldHidden,
          'access'    => $oldAccess,
        ];

        foreach($associatedFields as $field => $oldValue)
        {
          if(isset($data[$field]) && (int) $data[$field] !== $oldValue
            && !$this->checkAssociatedFieldPermissions($table, $field, 'jg_link_associated_categories', false))
          {
            return false;
          }
        }

        // Check if category has subcategories (children)
          if($this->getChildren($pk))
          {
            $hasChildren = true;
          }

          // Check if category has images
          if($this->getNumImages($pk) != 0)
          {
            $hasImages = true;
          }

          // Check if filesystem adapter has changed
          $old_params  = json_decode($table->params);
          $old_adapter = $old_params->{'jg_filesystem'} ?? '';

          // Disabled form fields are not submitted. Keep the stored adapter in that case.
          if(!isset($data['params']) || !\is_array($data['params']))
          {
            $data['params'] = (array) $old_params;
          }

          if(!\array_key_exists('jg_filesystem', $data['params']))
          {
            $data['params']['jg_filesystem'] = $old_adapter;
          }
          elseif($old_adapter != $data['params']['jg_filesystem'])
          {
            $adapterChanged = true;
          }
      }

        // Check that filesystem field content is allowed
        if($adapterChanged && $data['parent_id'] != 1)
        {
          // Only allowed in toplevel categories
          $this->setError(Text::_('COM_JOOMGALLERY_ERROR_FILESYSTEM_ONLY_TOP_LEVEL_CAT'));

          return false;
        }
        elseif($adapterChanged && ($hasChildren || $hasImages))
        {
          // Only allowed if there are no images and no subcategories
          $this->setError(Text::_('COM_JOOMGALLERY_ERROR_FILESYSTEM_ONLY_EMPTY_CAT'));

          return false;
        }

        // Handle folders if category was changed
        if(!$isNew && ($catMoved || $aliasChanged))
        {
          // Douplicate old data
          $old_table = clone $table;
        }

        if($catMoved || $isNew)
        {
          $table->setLocation($data['parent_id'], 'last-child');
        }
        elseif($aliasChanged)
        {
          // Make sure paths get updated correctly when alias is changed
          $table->setLocation($data['parent_id'], '');
        }

        // Create file manager service
        $manager = JoomHelper::getService('FileManager', [$data['parent_id']]);

        // Bind the data.
        if(!$table->bind($data))
        {
          $this->setError($table->getError());

          return false;
        }

        // Prepare the row for saving
        $this->prepareTable($table);

        // Check the data.
        if(!$table->check())
        {
          $this->setError($table->getError());

          return false;
        }

        // Check that there are rules set for new categories
        // It can happen for users without 'core.admin' permission that there are no rules in the request
        if($isNew && empty($table->getRules('all')))
        {
          $form = $this->getForm();
          $table->setEmptyRules($form);
        }

        // Trigger the before save event.
        $result = $app->triggerEvent($this->event_before_save, [$context, $table, $isNew, $data]);

        // Stop storing data if one of the plugins returns false
        if(\in_array(false, $result, true))
        {
          $this->setError($table->getError());
          $this->component->addLog($table->getError(), 'error', 'jerror');

          return false;
        }

        // Stop storing data when maximum user categories is exceeded (only in frontend)
        if($this->app->isClient('site'))
        {
          // Get user
          $userid = Factory::getApplication()->getIdentity()->id;

          $db = Factory::getContainer()->get(DatabaseInterface::class);

          $query = $db->getQuery(true)
                ->select('COUNT(id)')
                ->from(_JOOM_TABLE_CATEGORIES)
                ->where('created_by = ' . \intval($userid));

          $db->setQuery($query);

          $usercategories    = $db->loadResult();
          $maxusercategories = $this->component->getConfig()->get('jg_maxusercat');

          // Increment amount user categories when creating a new category
          if($isNew)
          {
            $usercategories++;
          }

          if($usercategories > $maxusercategories)
          {
            $this->setError(Text::sprintf('COM_JOOMGALLERY_USER_MAXUSERCAT_EXCEEDED', $maxusercategories));
            $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_USER_MAXUSERCAT_EXCEEDED', $maxusercategories), 'error', 'jerror');

            return false;
          }
        }

        // Filesystem changes
        $filesystem_success = true;

        // Track folders created for a new category.
        if(!$isNew && ($catMoved || $aliasChanged))
        {
          // Moving and renaming of folders will happen after storing the DB
          if($catMoved && ($aliasChanged || ($table->alias != $old_table->alias)))
          {
            // Moving and renaming folders at the same time is not possible
            $this->setError(Text::_('COM_JOOMGALLERY_ERROR_CAT_RENAME_AND_MOVE'));
            $this->component->addLog(Text::_('COM_JOOMGALLERY_ERROR_CAT_RENAME_AND_MOVE'), 'error', 'jerror');

            return false;
          }
        }
        elseif($isNew || !$this->component->getConfig()->get('jg_compatibility_mode', 0))
        {
        // Create folders
        $filesystem_success = $manager->createCategory(
            $table->alias,
            $table->parent_id,
            'jerror',
            $createdCategoryFolders
        );
        }

        // Dont store the table if filesystem changes was not successful
        if(!$filesystem_success)
        {
          $this->component->addError(Text::_('COM_JOOMGALLERY_ERROR_SAVE_FILESYSTEM_ERROR'));

          $rollbackCategoryFolders();

          return false;
        }

        // Start transaction for creating a language variant.
        if($isLanguageVariant && $isNew)
        {
          $db->transactionStart();
          $transactionStarted = true;
        }

        // Store the data.
        if(!$table->store())
        {
          $this->setError($table->getError());
          $this->component->addLog($table->getError(), 'error', 'jerror');

          $rollbackTransaction();
          $rollbackCategoryFolders();

          return false;
        }

        if(!$isNew)
        {
          $fields = [
            'published' => $oldPublished,
            'hidden'    => $oldHidden,
            'access'    => $oldAccess,
          ];

          foreach($fields as $field => $oldValue)
          {
            if($oldValue !== (int) $table->$field)
            {
              $this->syncAssociatedField($table, $field, $table->$field, 'jg_link_associated_categories');
            }
          }
        }

        // Handle folders if parent category was changed
        if(!$isNew && $catMoved)
        {
          // Get path back from old location temporarily
          $table->setPathWithLocation(true);

          // Move folder (including files and subfolders)
          if(!$manager->moveCategory($old_table, $table->parent_id))
          {
            $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_ERROR_MOVE_CATEGORY', $manager->paths['src'], $manager->paths['dest']));
            $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_MOVE_CATEGORY', $manager->paths['src'], $manager->paths['dest']), 'error', 'jerror');

            $rollbackTransaction();

            return false;
          }

          // Reset path
          $table->setPathWithLocation(false);

          // Adjust path of subcategory records
          if(!$this->fixChildrenPath($table, $old_table))
          {
            $rollbackTransaction();

            return false;
          }
        }
        // Handle folders if alias was changed
        elseif(!$isNew && $aliasChanged)
        {
          // Get path back from old location temporarily
          $table->setPathWithLocation(true);

          // Get new folder name
          $folder_name = $table->alias;

          if($this->component->getConfig()->get('jg_compatibility_mode', 0))
          {
            $static_name = basename($table->static_path);

            if(preg_match('/_([0-9]+)$/', $static_name))
            {
              // We found a numeric value at the end of the folder name: e.g alias_6
              // Therefore we use the static folder name instead
              $folder_name = $static_name;
            }
          }

          // Rename folder
          if(!$manager->renameCategory($old_table, $folder_name))
          {
            $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_ERROR_RENAME_CATEGORY', $manager->paths['src'], $manager->paths['dest']));
            $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_RENAME_CATEGORY', $manager->paths['src'], $manager->paths['dest']), 'error', 'jerror');

            $rollbackTransaction();

            return false;
          }

          // Reset path
          $table->setPathWithLocation(false);

          // Update paths of shared image references
          $oldPath = $manager->getCatPath($old_table);
          $newPath = $manager->getCatPath($table);

          if(!$manager->updateImageReferencePaths($oldPath, $newPath))
          {
            $rollbackTransaction();

            return false;
          }

          // Adjust path of subcategory records
          if(!$this->fixChildrenPath($table, $old_table))
          {
            $rollbackTransaction();

            return false;
          }
        }

          // Action already perfromed

        // Handle folders if record gets copied
        if($isNew && $isCopy)
        {
          // Get source image id
          $source_id = $app->input->get('origin_id', false, 'INT');

          // Copy folder (including files and subfolders)
          //$manager->copyCategory($source_id, $table);
        }

        // Clean the cache.
        $this->cleanCache();

        // Trigger the after save event.
        $app->triggerEvent($this->event_after_save, [$context, $table, $isNew, $data]);

        // Create/update associations.
        if($this->associationsContext && Associations::isEnabled())
        {
          if($isLanguageVariant && $sourceId > 0)
          {
            $data['associations'] = $preparedAssociations;
          }

          if(\array_key_exists('associations', $data)
            && !$this->createAssociations($table, $data['associations'], $transactionStarted))
          {
            $rollbackTransaction();
            $rollbackCategoryFolders();

            return false;
          }
        }

        // Commit the transaction after successful association creation.
        if($transactionStarted)
        {
          $db->transactionCommit();
          $transactionStarted = false;
        }

        // Show the success message only after the category was saved successfully.
        if(!empty($createdCategoryFolders))
        {
        $this->component->addDebug(
            Text::sprintf('COM_JOOMGALLERY_SERVICE_SUCCESS_CREATE_CATEGORY', $table->alias)
        );
        }
    }
    catch(\Throwable $e)
    {
      $rollbackTransaction();
      $rollbackCategoryFolders();
      $this->setError($e->getMessage());
      $this->component->addLog($e->getMessage(), 'error', 'jerror');

      return false;
    }

    // Output warning messages
    if(\count($this->component->getWarning()) > 0)
    {
      $this->component->printWarning();
    }

    // Output debug data
    if(\count($this->component->getDebug()) > 0)
    {
      $this->component->printDebug();
    }

    // Set state
    if(isset($table->$key))
    {
      $this->setState($this->getName() . '.id', $table->$key);
    }

    $this->setState($this->getName() . '.new', $isNew);

    // Redirect to associations
    if($app->input->get('task') == 'editAssociations')
    {
      return $this->redirectToAssociations($data);
    }

    return true;
  }

  /**
   * Method rebuild the entire nested set tree.
   * @return  boolean  False on failure or error, true otherwise.
   * @since   4.0.0
   */
  public function rebuild()
  {
    $table = $this->getTable();

    if(!$table->rebuild())
    {
      $this->setError($table->getError());
      $this->component->addLog($table->getError(), 'error', 'jerror');

      return false;
    }

    $this->cleanCache();

    return true;
  }

  /**
   * Method to publish or unpublish categories and synchronize associated categories.
   *
   * @param   array    &$pks   A list of the primary keys to change.
   * @param   integer  $value  The published state.
   *
   * @return  boolean  True on success, false on failure.
   *
   * @since   4.5.0
   */
  public function publish(&$pks, $value = 1)
  {
    // The category-list state action can reach publish() before the component config is initialized.
    $this->component->createConfig();

    if($this->component->getConfig()->get('jg_link_associated_categories', 1)
      && $this->associationsContext
      && Associations::isEnabled())
    {
      $table = $this->getTable();

      foreach((array) $pks as $pk)
      {
        $table->reset();

        if(!$table->load($pk) || !$this->checkAssociatedFieldPermissions($table, 'published', 'jg_link_associated_categories'))
        {
          return false;
        }
      }
    }

    $result = parent::publish($pks, $value);

    if(!$result
      || !$this->component->getConfig()->get('jg_link_associated_categories', 1)
      || !$this->associationsContext
      || !Associations::isEnabled())
    {
      return $result;
    }

    $table = $this->getTable();

    foreach((array) $pks as $pk)
    {
      $table->reset();

      if($table->load($pk))
      {
        $this->syncAssociatedField($table, 'published', $value, 'jg_link_associated_categories');
      }
    }

    $this->cleanCache();

    return true;
  }

  /**
   * Method to save the reordered nested set tree.
   * First we save the new order values in the lft values of the changed ids.
   * Then we invoke the table rebuild to implement the new ordering.
   *
   * @param   array    $idArray   An array of primary key ids.
   * @param   integer  $lftArray  The lft value
   *
   * @return  boolean  False on failure or error, True otherwise
   *
   * @since   4.0.0
   */
  public function saveorder($idArray = null, $lftArray = null)
  {
    // Get an instance of the table object.
    $table = $this->getTable();

    if(!$table->saveorder($idArray, $lftArray))
    {
      $this->setError($table->getError());
      $this->component->addLog($table->getError(), 'error', 'jerror');

      return false;
    }

    // Clear the cache
    $this->cleanCache();

    return true;
  }

  /**
   * Method to duplicate an Category
   *
   * @param   array  &$pks  An array of primary key IDs.
   *
   * @return  boolean  True if successful.
   *
   * @throws  Exception
   */
  public function duplicate(&$pks)
  {
    $task = $this->app->input->get('task');

    // Set task to be save2copy
    $this->app->input->set('task', 'save2copy');

    $table = $this->getTable();

    foreach($pks as $pk)
    {
      if($table->load($pk, true))
      {
        // Reset the id to create a new record.
        $table->id = 0;

        // Remove unnecessary fields
        unset($table->form);
        $table->level            = null;
        $table->lft              = null;
        $table->rgt              = null;
        $table->alias            = null;
        $table->asset_id         = null;
        $table->published        = null;
        $table->in_hidden        = null;
        $table->created_time     = null;
        $table->created_by       = null;
        $table->modified_by      = null;
        $table->modified_time    = null;
        $table->checked_out      = null;
        $table->checked_out_time = null;

        // Export data from table
        $data = (array) $table->getFieldsValues();

        // Set the id of the origin category
        $this->app->input->set('origin_id', $pk);

        // Save the copy only if all source and destination checks pass.
        if(!$this->save($data))
        {
          $this->app->input->set('task', $task);

          throw new \Exception($this->getError());
        }
      }
      else
      {
        throw new \Exception($table->getError());
      }
    }

    // Reset official task
    $this->app->input->set('task', $task);

    // Clean cache
    $this->cleanCache();

    return true;
  }

  /**
   * Method to adjust path of child categories based on new path
   *
   * @param   Table    $table      Table object of the current category.
   * @param   Table    $old_table  Old table object of the current category.
   *
   * @return  boolean  True if successful.
   *
   * @throws  \Exception
   */
  public function fixChildrenPath($table, $old_table)
  {
    if(\is_null($table) || empty($table->id))
    {
      $this->component->addLog('To fix child category paths, table has to be loaded.', 'error', 'jerror');
      throw new \Exception('To fix child category paths, table has to be loaded.');
    }

    // Get a list of children ids
    $children = $this->getChildren($table->id, false, true);

    foreach($children as $key => $cat)
    {
      $child_table = $this->getTable();
      $child_table->load($cat['id']);

      // Change path
      $pos = strpos($child_table->path, $old_table->path);

      if($pos !== false)
      {
        $child_table->path = substr_replace($child_table->path, $table->path, $pos, \strlen($old_table->path));
      }

      // Change static path
      if($this->component->getConfig()->get('jg_compatibility_mode', 0))
      {
        $static_pos = strpos($child_table->static_path, $old_table->static_path);

        if($static_pos !== false)
        {
          $child_table->static_path = substr_replace($child_table->static_path, $table->static_path, $static_pos, \strlen($old_table->static_path));
        }
      }

      // Store the data.
      if(!$child_table->store())
      {
        $this->setError('Child category (ID=' . $cat['id'] . ') tells: ' . $child_table->getError());
        $this->component->addLog('Child category (ID=' . $cat['id'] . ') tells: ' . $child_table->getError(), 'error', 'jerror');

        return false;
      }
    }

    return true;
  }

  /**
   * Get children categories.
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   bool     $self      Include current node id (default: false)
   * @param   bool     $setError  True to set an Error if no children found (default: false)
   *
   * @return  mixed    An array of categories or false if an error occurs.
   *
   * @since   4.0.0
   */
  public function getChildren($pk = null, $self = false, $setError = false)
  {
    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk = \intval($this->item->id);
    }

    $table = $this->getTable();

    if($table->load($pk) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    // add root category
    $root = false;

    if($pk == 1 && $self)
    {
      $root = true;
    }

    $children = $table->getNodeTree('children', $self, $root);

    if(!$children)
    {
      if($setError)
      {
        $this->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');
      }

      return false;
    }

    return $children;
  }

  /**
   * Get parent categories.
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   bool     $self      Include current node id (default: false)
   * @param   bool     $root      Include root node (default: false)
   * @param   bool     $setError  True to set an Error if no parents found (default: false)
   *
   * @return  mixed    An array of categories or false if an error occurs.
   *
   * @since   4.0.0
   */
  public function getParents($pk = null, $self = false, $root = false, $setError = false)
  {
    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk = \intval($this->item->id);
    }

    $table = $this->getTable();

    if($table->load($pk) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    $parents = $table->getNodeTree('parents', $self, $root);

    if(!$parents)
    {
      if($setError)
      {
        $this->setError($table->getError());
        $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');
      }

      return false;
    }

    return $parents;
  }

  /**
   * Get category tree
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   bool     $self      Include current node id (default: false)
   * @param   bool     $root      Include root node (default: false)
   * @param   bool     $setError  True to set an Error if tree is empty (default: false)
   *
   * @return  mixed    An array of categories or false if an error occurs.
   *
   * @since   4.0.0
   */
  public function getTree($pk = null, $root = false, $setError = false)
  {
    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk = \intval($this->item->id);
    }

    $table = $this->getTable();

    if($table->load($pk) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    $tree = $table->getNodeTree('cpl', true, $root);

    if(!$tree)
    {
      if($setError)
      {
        $this->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');
      }

      return false;
    }

    return $tree;
  }

  /**
   * Get direct left or right sibling (adjacent) of the category.
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   string   $side      Left or right side ribling.
   * @param   bool     $setError  True to set an Error if no sibling found (default: false)
   *
   * @return  mixed    List of sibling or false if an error occurs.
   *
   * @since   4.0.0
   */
  public function getSibling($pk, $side, $setError = false)
  {
    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk = \intval($this->item->id);
    }

    $table = $this->getTable();

    if($table->load($pk) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    $sibling = $table->getSibling($side, true);

    if(!$sibling)
    {
      if($setError)
      {
        $this->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');
      }

      return false;
    }

    return $sibling;
  }

  /**
   * Get all left and/or right siblings (adjacent) of the category.
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   string   $side      Left, right or both sides siblings.
   * @param   bool     $setError  True to set an Error if no siblings found (default: false)
   *
   * @return  mixed    List of siblings or false if an error occurs.
   *
   * @since   4.0.0
   */
  public function getSiblings($pk, $side, $setError = false)
  {
    $parent_id = null;

    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk        = \intval($this->item->id);
      $parent_id = \intval($this->item->parent_id);
    }

    // Load category table
    $table = $this->getTable();

    if($table->load($pk) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    if(\is_null($parent_id))
    {
      $parent_id = \intval($table->parent_id);
    }

    // Load parent table
    $ptable = $this->getTable();

    if($ptable->load($parent_id) === false)
    {
      $this->setError(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $parent_id));
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CATEGORY_NOT_EXIST', $pk), 'error', 'jerror');

      return false;
    }

    $sibling = $table->getSibling($side, false, $ptable);

    if(!$sibling)
    {
      if($setError)
      {
        $this->setError($table->getError());
        $this->component->addLog($table->getError(), 'error', 'jerror');
      }

      return false;
    }

    return $sibling;
  }

  /**
   * Get the number of images in this category
   *
   * @param   integer  $pk        The id of the primary key.
   * @param   bool     $setError  True to set an Error if no images are found (default: false)
   *
   * @return  integer  Number of images in this category
   *
   * @since   4.0.0
   */
  public function getNumImages($pk, $setError = false)
  {
    if(\is_null($pk) && !\is_null($this->item) && isset($this->item->id))
    {
      $pk = \intval($this->item->id);
    }

    // Create a new query object.
    $db    = $this->getDbo();
    $query = $db->getQuery(true);

    $query->select('COUNT(*)')
          ->from($db->quoteName(_JOOM_TABLE_IMAGES))
          ->where($db->quoteName('catid') . ' = ' . $db->quote($pk));

    try
    {
      $db->setQuery($query);
      $count = \intval($db->loadResult());
    }
    catch(\Exception $e)
    {
      $this->setError($e->getMessage());
    }

    if(!$count && $setError)
    {
      $this->setError(Text::_('COM_JOOMGALLERY_ERROR_NO_IMAGES_FOUND'));
    }

    return $count;
  }
  protected function preprocessForm(\Joomla\CMS\Form\Form $form, $data, $group = 'content')
  {
    $languages = \Joomla\CMS\Language\LanguageHelper::getContentLanguages(false, false, null, 'ordering', 'asc');

    if(\count($languages) > 1)
    {
        $addform = new \SimpleXMLElement('<form />');
        $fields  = $addform->addChild('fields');
        $fields->addAttribute('name', 'associations');

        $fieldset = $fields->addChild('fieldset');
        $fieldset->addAttribute('name', 'item_associations');
        $fieldset->addAttribute('addfieldprefix', 'Joomla\Component\Categories\Administrator\Field');

        $currentLanguage = \is_object($data)
          ? ($data->language ?? '')
          : ($data['language'] ?? '');

        foreach($languages as $language)
        {
          if($language->lang_code === $currentLanguage)
          {
            continue;
          }

          $field = $fieldset->addChild('field');
          $field->addAttribute('name', $language->lang_code);
          $field->addAttribute('type', 'jgcategory');
          $field->addAttribute('forcedLanguage', $language->lang_code);
          $field->addAttribute('language', $language->lang_code);
          $field->addAttribute('label', $language->title);
          $field->addAttribute('translate_label', 'false');
          $field->addAttribute('extension', 'com_joomgallery');
          $field->addAttribute('select', 'true');
          $field->addAttribute('new', 'true');
          $field->addAttribute('edit', 'true');
          $field->addAttribute('clear', 'true');
          $field->addAttribute('propagate', 'true');
        }

        $form->load($addform, false);
    }

    parent::preprocessForm($form, $data, $group);
  }
}
