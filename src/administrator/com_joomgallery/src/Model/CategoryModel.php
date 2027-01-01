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
use Joomgallery\Component\Joomgallery\Administrator\Table\CategoryTable;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\DatabaseInterface;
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

    if(!$this->canManageCategoryRules())
    {
      foreach(array_keys(CategoryTable::RULE_FIELDS) as $field)
      {
        $form->setFieldAttribute($field, 'filter', 'unset');
      }
    }

    // Apply filter to exclude child categories
    $children = $form->getFieldAttribute('parent_id', 'children', 'true');
    $children = filter_var($children, FILTER_VALIDATE_BOOLEAN);

    if(!$children)
    {
      $form->setFieldAttribute('parent_id', 'exclude', $id);
    }

    // Apply filter for current category on thumbnail field
    $form->setFieldAttribute('thumbnail', 'categories', $id);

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
            $this->setError($table->getError());
            $this->component->addLog($table->getError(), 'error', 'jerror');

            return false;
          }

          // Create file manager service
          $manager = JoomHelper::getService('FileManager', [$table->id]);

          // Delete corresponding folders
          if(!$manager->deleteCategory($table, $force_delete))
          {
            $this->setError($this->component->getDebug(true));
            $this->component->addLog($this->component->getDebug(true) . '; Category ID: ' . $pk, 'error', 'jerror');

            return false;
          }

          // Multilanguage: if associated, delete the item in the _associations table
          if($this->associationsContext && Associations::isEnabled())
          {
            $db    = $this->getDbo();
            $query = $db->getQuery(true)
            ->select(
                [
                  'COUNT(*) AS ' . $db->quoteName('count'),
                  $db->quoteName('as1.key'),
                ]
            )
              ->from($db->quoteName('#__associations', 'as1'))
              ->join('LEFT', $db->quoteName('#__associations', 'as2'), $db->quoteName('as1.key') . ' = ' . $db->quoteName('as2.key'))
            ->where(
                [
                  $db->quoteName('as1.context') . ' = :context',
                  $db->quoteName('as1.id') . ' = :pk',
                ]
            )
              ->bind(':context', $this->associationsContext)
              ->bind(':pk', $pk, ParameterType::INTEGER)
              ->group($db->quoteName('as1.key'));

            $db->setQuery($query);
            $row = $db->loadAssoc();

            if(!empty($row['count']))
            {
              $query = $db->getQuery(true)
                ->delete($db->quoteName('#__associations'))
                ->where(
                    [
                      $db->quoteName('context') . ' = :context',
                      $db->quoteName('key') . ' = :key',
                    ]
                )
                ->bind(':context', $this->associationsContext)
                ->bind(':key', $row['key']);

              if($row['count'] > 2)
              {
                $query->where($db->quoteName('id') . ' = :pk')
                  ->bind(':pk', $pk, ParameterType::INTEGER);
              }

              $db->setQuery($query);
              $db->execute();
            }
          }

          if(!$table->delete($pk))
          {
            $this->setError($table->getError());
            $this->component->addLog($table->getError(), 'error', 'jerror');

            return false;
          }

          // Trigger the after event.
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
        $this->setError($table->getError());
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
   * Check the component permission for managing category and image ACL rules.
   *
   * @return  bool  True if the current user may administer JoomGallery permissions.
   *
   * @since   4.5.0
   */
  public function canManageCategoryRules(): bool
  {
    return $this->getAcl()->checkACL('core.admin', _JOOM_OPTION);
  }

  /**
   * Validate a changed category thumbnail against its stored source image.
   *
   * @param   int  $imageId     Selected image ID.
   * @param   int  $categoryId  Category being saved.
   *
   * @return  bool  True if the image is eligible for this category.
   *
   * @since   4.5.0
   */
  private function canSetThumbnail(int $imageId, int $categoryId): bool
  {
    try
    {
      $image = JoomHelper::getRecord('image', $imageId);

      if(!$image || (int) $image->catid !== $categoryId)
      {
        return false;
      }

      if(!$this->app->isClient('site'))
      {
        return true;
      }

      $model = $this->component->getMVCFactory()->createModel('Image', 'Administrator');

      return $model->canReadThumbnailSource($image);
    }
    catch (\Exception $e)
    {
      return false;
    }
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
      $allowed = $this->canEdit($table) && ((int) $table->parent_id === $destinationId || $this->canCreate($destination));
    }

    if(!$allowed)
    {
      $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_NOT_PERMITTED'));

      return false;
    }

    // A new category, including a copy, cannot reuse a source category's thumbnail.
    if((int) $pk === 0)
    {
      $data['thumbnail'] = 0;
    }
    elseif(\array_key_exists('thumbnail', $data))
    {
      $thumbnailId = $data['thumbnail'] === '' || $data['thumbnail'] === null
        ? 0
        : filter_var($data['thumbnail'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

      if($thumbnailId === false || ($thumbnailId > 0 && $thumbnailId !== (int) $table->thumbnail && !$this->canSetThumbnail($thumbnailId, (int) $pk)))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_SAVE_NOT_PERMITTED'));

        return false;
      }

      $data['thumbnail'] = $thumbnailId;
    }

    // IDs for ACL assets come from the stored record and table, never the save payload.
    unset($data['asset_id'], $data['asset_id_image'], $data['_rules'], $data['def_itemtype']);

    if(array_intersect_key($data, CategoryTable::RULE_FIELDS) && !$this->canManageCategoryRules())
    {
      $data = array_diff_key($data, CategoryTable::RULE_FIELDS);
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


    // Change language to 'All' if multilangugae is not enabled
    if(!Multilanguage::isEnabled())
    {
      $data['language'] = '*';
    }

    // Include the plugins for the save events.
    PluginHelper::importPlugin($this->events_map['save']);

    // Allow an exception to be thrown.
    try
    {
      // Load the row if saving an existing record.
      if($pk > 0)
      {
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
          $filesystem_success = $manager->createCategory($table->alias, $table->parent_id);
        }

        // Dont store the table if filesystem changes was not successful
        if(!$filesystem_success)
        {
          $this->component->addError(Text::_('COM_JOOMGALLERY_ERROR_SAVE_FILESYSTEM_ERROR'));

          return false;
        }

        // Store the data.
        if(!$table->store())
        {
          $this->setError($table->getError());
          $this->component->addLog($table->getError(), 'error', 'jerror');

          return false;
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

            return false;
          }

          // Reset path
          $table->setPathWithLocation(false);

          // Adjust path of subcategory records
          if(!$this->fixChildrenPath($table, $old_table))
          {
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

            return false;
          }

          // Reset path
          $table->setPathWithLocation(false);

          // Adjust path of subcategory records
          if(!$this->fixChildrenPath($table, $old_table))
          {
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
    }
    catch(\Exception $e)
    {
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

    // Create/update associations
    if($this->associationsContext && Associations::isEnabled() && !empty($data['associations']))
    {
      $this->createAssociations($table, $data['associations']);
    }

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
   * Save submitted positions for categories within their existing parent groups.
   *
   * @param   array|null  $idArray   Submitted category IDs.
   * @param   array|null  $lftArray  Proposed positions keyed to the submitted IDs.
   *
   * @return  bool  True if the complete reorder was accepted.
   *
   * @since   4.0.0
   */
  public function saveorder($idArray = null, $lftArray = null)
  {
    if( !\is_array($idArray) || !\is_array($lftArray) || !$idArray ||
        array_diff_key($idArray, $lftArray) || array_diff_key($lftArray, $idArray)
      )
    {
      $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

      return false;
    }

    $positions = [];

    foreach($idArray as $key => $value)
    {
      $id       = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);
      $position = filter_var($lftArray[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

      if($id === false || $position === false || isset($positions[$id]))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

        return false;
      }

      $positions[$id] = $position;
    }

    return $this->applyCategoryOrder($positions);
  }

  /**
   * Move the selected categories one place within their sibling groups.
   *
   * @param   array  $pks    Selected category IDs.
   * @param   int    $delta  Direction, -1 for up and 1 for down.
   *
   * @return  bool  True if the complete reorder was accepted.
   *
   * @since   4.5.0
   */
  public function reorder($pks, $delta = 0)
  {
    $positions = [];

    foreach((array) $pks as $pk)
    {
      $id = filter_var($pk, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2]]);

      if($id === false || isset($positions[$id]))
      {
        $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

        return false;
      }

      $positions[$id] = 0;
    }

    if(!$positions || !\in_array($delta, [-1, 1], true))
    {
      $this->setError(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));

      return false;
    }

    return $this->applyCategoryOrder($positions, $delta);
  }

  /**
   * Authorize all affected siblings and save their canonical nested-set order atomically.
   *
   * @param   array  $positions  Submitted positions indexed by category ID.
   * @param   int    $delta      Legacy move direction, or 0 for explicit positions.
   *
   * @return  bool  True if all changes were committed.
   *
   * @since   4.5.0
   */
  private function applyCategoryOrder(array $positions, int $delta = 0): bool
  {
    $table       = $this->getTable();
    $db          = $table->getDatabase();
    $denied      = Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED');
    $transaction = false;

    try
    {
      $db->transactionStart(true);
      $transaction = true;

      // The same transaction protects the sibling snapshot and the table's nested-set rebuild.
      $query = $db->createQuery()
        ->select($db->quoteName(['id', 'parent_id', 'lft', 'created_by', 'checked_out']))
        ->from($db->quoteName(_JOOM_TABLE_CATEGORIES))
        ->order($db->quoteName(['lft', 'id']));
      $rows  = $db->setQuery((string) $query . ' FOR UPDATE')->loadObjectList('id');

      if(array_diff_key($positions, $rows))
      {
        throw new \RuntimeException($denied);
      }

      $groups = [];

      foreach($rows as $row)
      {
        $groups[(int) $row->parent_id][(int) $row->id] = $row;
      }

      $idArray  = [];
      $lftArray = [];
      $userId   = (int) $this->app->getIdentity()->id;

      foreach($groups as $siblings)
      {
        $submitted = array_intersect_key($positions, $siblings);

        if(!$submitted)
        {
          continue;
        }

        $oldOrder = array_keys($siblings);
        $newOrder = $oldOrder;

        if($delta === 0)
        {
          // Break ties by the existing order, including siblings absent from the payload.
          $oldIndexes = array_flip($oldOrder);
        usort(
            $newOrder,
            static function (int $a, int $b) use ($submitted, $siblings, $oldIndexes): int {
              return ($submitted[$a] ?? (int) $siblings[$a]->lft) <=> ($submitted[$b] ?? (int) $siblings[$b]->lft)
                ?: $oldIndexes[$a] <=> $oldIndexes[$b];
            }
        );
        }
        else
        {
          foreach(array_keys($submitted) as $id)
          {
            $index     = array_search($id, $newOrder, true);
            $neighbour = $index + $delta;

            if(!isset($newOrder[$neighbour]))
            {
              throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));
            }

            [$newOrder[$index], $newOrder[$neighbour]] = [$newOrder[$neighbour], $newOrder[$index]];
          }
        }

        $this->authorizeCategoryOrder($siblings, $submitted, $oldOrder, $newOrder, $userId);

        // Store only valid positions already occupied within this sibling group.
        foreach($newOrder as $index => $id)
        {
          if($id !== $oldOrder[$index])
          {
            $idArray[]  = $id;
            $lftArray[] = (int) $siblings[$oldOrder[$index]]->lft;
          }
        }
      }

      if($idArray && !$table->saveorder($idArray, $lftArray))
      {
        throw new \RuntimeException($table->getError() ?: $denied);
      }

      $db->transactionCommit(true);
    }
    catch (\Throwable $e)
    {
      if($transaction)
      {
        $db->transactionRollback(true);
      }

      $this->setError($denied);
      $this->component->addLog($e->getMessage(), 'warning', 'jerror');

      return false;
    }

    $this->cleanCache();

    return true;
  }

  /**
   * Check submitted categories and every sibling crossed by a change.
   *
   * @param   array  $siblings   Stored rows indexed by category ID.
   * @param   array  $submitted  Submitted IDs and positions in this group.
   * @param   array  $oldOrder   Sibling IDs in their current order.
   * @param   array  $newOrder   Sibling IDs in their proposed order.
   * @param   int    $userId     Current Joomla user ID.
   *
   * @return  void
   *
   * @since   4.5.0
   * @throws  \RuntimeException  If an affected category cannot be reordered.
   */
  private function authorizeCategoryOrder(array $siblings, array $submitted, array $oldOrder, array $newOrder, int $userId): void
  {
    $oldIndexes = array_flip($oldOrder);
    $intervals  = [];

    foreach($newOrder as $index => $id)
    {
      $oldIndex = $oldIndexes[$id];

      if($oldIndex !== $index)
      {
        $start             = min($oldIndex, $index);
        $end               = max($oldIndex, $index) + 1;
        $intervals[$start] = ($intervals[$start] ?? 0) + 1;
        $intervals[$end]   = ($intervals[$end] ?? 0) - 1;
      }
    }

    $crossed = 0;

    foreach($oldOrder as $index => $id)
    {
      $crossed += $intervals[$index] ?? 0;
      $row      = $siblings[$id];

      if(($crossed > 0 || isset($submitted[$id]))
        && ($id <= 1 || ((int) $row->checked_out > 0 && (int) $row->checked_out !== $userId) || !$this->canEditState($row)))
      {
        throw new \RuntimeException(Text::_('JLIB_APPLICATION_ERROR_EDITSTATE_NOT_PERMITTED'));
      }
    }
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
}
