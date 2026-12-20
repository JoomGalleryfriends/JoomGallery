<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Controller;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Controller\JoomAdminController;
use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Router\Route;
use Joomla\Input\Input;
use Joomla\Utilities\ArrayHelper;

/**
 * Images list controller class.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class ImagesController extends JoomAdminController
{
  /**
   * Constructor.
   *
   * @param   array                $config   An optional associative array of configuration settings.
   *                                         Recognized key values include 'name', 'default_task', 'model_path', and
   *                                         'view_path' (this list is not meant to be comprehensive).
   * @param   MVCFactoryInterface  $factory  The factory.
   * @param   CMSApplication       $app      The Application for the dispatcher
   * @param   Input                $input    The Input object for the request
   *
   * @since   4.0.0
   */
  public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?CMSApplication $app = null, ?Input $input = null)
  {
    parent::__construct($config, $factory, $app, $input);

    // Define standard task mappings.
    $this->registerTask('featured', 'feature');
    $this->registerTask('unfeatured', 'feature');

    $this->registerTask('approved', 'approve');
    $this->registerTask('unapproved', 'approve');
  }

  /**
   * Method to publish a list of items
   *
   * @return  void
   *
   * @since   4.0
   */
  public function publish()
  {
    $this->changeState('publish');
  }

  /**
   * Method to feature a list of items
   *
   * @return  void
   *
   * @since   4.0
   */
  public function feature()
  {
    $this->changeState('feature');
  }

  /**
   * Method to approve a list of items
   *
   * @return  void
   *
   * @since   4.0
   */
  public function approve()
  {
    $this->changeState('approve');
  }

  /**
   * Method to clone existing Images
   *
   * @return  void
   *
   * @throws  \Exception
   */
  public function duplicate()
  {
    // Check for request forgeries
    $this->checkToken();

    // Get id(s)
    $pks = $this->input->post->get('cid', [], 'array');

    try
    {
      if(empty($pks))
      {
        throw new \Exception(Text::_('JERROR_NO_ITEMS_SELECTED'));
      }

      ArrayHelper::toInteger($pks);
      $model = $this->getModel();
      $model->duplicate($pks);

      if(\count($pks) > 1)
      {
        $this->setMessage(Text::_('COM_JOOMGALLERY_ITEMS_SUCCESS_DUPLICATED'));
        $this->component->addLog(Text::_('COM_JOOMGALLERY_ITEMS_SUCCESS_DUPLICATED'), 'info', 'jerror');
      }
      else
      {
        $this->setMessage(Text::_('COM_JOOMGALLERY_ITEM_SUCCESS_DUPLICATED'));
        $this->component->addLog(Text::_('COM_JOOMGALLERY_ITEM_SUCCESS_DUPLICATED'), 'info', 'jerror');
      }
    }
    catch(\Exception $e)
    {
      $this->component->addLog($e->getMessage(), 'warning', 'jerror');

      Factory::getApplication()->enqueueMessage($e->getMessage(), 'warning');
    }

    $this->setRedirect('index.php?option=' . _JOOM_OPTION . '&view=images');
  }

  /**
   * Open the view for associating unassociated images.
   *
   * @return  void
   *
   * @since   4.6.0
   */
  public function associateUnassociated()
  {
    // Check for request forgeries
    $this->checkToken();

    // Check access permissions
    if(!$this->getAcl()->checkACL('core.edit'))
    {
      throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
    }

    $this->setRedirect(
        'index.php?option=' . _JOOM_OPTION . '&view=images&layout=associate'
    );
  }


  /**
   * Save language variants submitted from the associate view.
   *
   * @return  void
   *
   * @since   4.6.0
   */
  public function saveBatch()
  {
    $this->checkToken();

    if(!$this->getAcl()->checkACL('core.edit'))
    {
      throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
    }

    $translations = $this->input->post->get('translations', [], 'array');
    $model        = $this->getModel();
    $created      = 0;
    $errors       = [];

    foreach($translations as $sourceId => $languages)
    {
      $sourceId = (int) $sourceId;

      if($sourceId <= 0 || !\is_array($languages))
      {
        continue;
      }

      $sourceImage = JoomHelper::getRecord('image', $sourceId);

      if(!$sourceImage || empty($sourceImage->catid))
      {
        $errors[] = Text::sprintf(
            'COM_JOOMGALLERY_ASSOCIATE_ERROR_INVALID_DATA',
            $sourceId
        );
      }

      foreach($languages as $language => $fields)
      {
        if(!\is_array($fields))
        {
          continue;
        }

        $title = trim((string) ($fields['title'] ?? ''));

        if($title === '')
        {
          continue;
        }

        $language = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $language);

        if($language === '')
        {
        $errors[] = Text::sprintf(
            'COM_JOOMGALLERY_ASSOCIATE_ERROR_INVALID_DATA',
            $sourceId
        );
        }

        // Resolve the target category for the requested language.
        $categoryAssociations = Associations::getAssociations(
            'com_joomgallery',
            '#__joomgallery_categories',
            'com_joomgallery.category',
            (int) $sourceImage->catid,
            'id',
            '',
            ''
        );

        if(!isset($categoryAssociations[$language]))
        {
        $errors[] = Text::sprintf(
            'COM_JOOMGALLERY_ASSOCIATE_ERROR_NO_CATEGORY',
            $sourceId,
            $language
        );
          continue;
        }

        $targetCategoryId = (int) $categoryAssociations[$language]->id;

        $data = [
          'id'          => 0,
          'catid'       => $targetCategoryId,
          'title'       => $title,
          'alias'       => trim((string) ($fields['alias'] ?? '')),
          'description' => (string) ($fields['description'] ?? ''),
        ];

        $this->input->set('origin_id', $sourceId);
        $this->input->set('forcedLanguage', $language);

        try
        {
          if($model->save($data))
          {
            $created++;
          }
          else
          {
            $errors[] = Text::sprintf(
                'COM_JOOMGALLERY_ASSOCIATE_ERROR_SAVE',
                $sourceId,
                $language,
                $model->getError()
            );
          }
        }
        catch(\Throwable $e)
        {
        $errors[] = Text::sprintf(
            'COM_JOOMGALLERY_ASSOCIATE_ERROR_SAVE',
            $sourceId,
            $language,
            $e->getMessage()
        );
        }
      }
    }

    // Reset request values after processing.
    $this->input->set('origin_id', 0);
    $this->input->set('forcedLanguage', '');

    if($created > 0)
    {
      $this->setMessage(Text::_('JLIB_APPLICATION_SAVE_SUCCESS'));
    }

    foreach($errors as $error)
    {
      Factory::getApplication()->enqueueMessage($error, 'warning');
    }

    if($this->input->post->getInt('save2'))
    {
    $this->setRedirect(
        'index.php?option=' . _JOOM_OPTION . '&view=images'
    );
    }
    else
    {
    $this->setRedirect(
        'index.php?option=' . _JOOM_OPTION . '&view=images&layout=associate'
    );
    }
  }

  /**
   * Method to recreate imagetypes of existing Images
   *
   * @return  void
   *
   * @throws  \Exception
   */
  public function recreate()
  {
    $this->checkToken();

    $pks  = $this->input->post->get('cid', [], 'array');
    $type = $this->input->post->get('type', 'thumbnail', 'cmd');

    try
    {
      if(empty($pks))
      {
        throw new \Exception(Text::_('JERROR_NO_ITEMS_SELECTED'));
      }

      // Load task definition
      $com_scheduler = Factory::getApplication()->bootComponent('com_scheduler');
      $listModel     = $com_scheduler->getMVCFactory()->createModel('Tasks', 'administrator');
      $listModel->getState();
      $listModel->setState('filter.state', 1);
      $listModel->setState('filter.type', 'joomgalleryTask.recreateImage');
      $scheduler_items = $listModel->getItems();

      if(empty($scheduler_items))
      {
        // No scheduler task found
        throw new \Exception(Text::sprintf('COM_JOOMGALLERY_TASK_ERROR_NO_SCHEDULER', 'recreate'));
      }

      // Try to guess the scheduler task
      $scheduler_id = $scheduler_items[0]->id;

      foreach($scheduler_items as $scheduler_task)
      {
        if(str_contains(strtolower($scheduler_task->title), $type))
        {
          // Scheduler task found with correct type in title
          $scheduler_id = $scheduler_task->id;

          break;
        }
      }

      ArrayHelper::toInteger($pks);
      $taskModel = $this->factory->createModel('Task', 'Administrator');
      $shortRef  = bin2hex(random_bytes(3));

      $taskData = [
        'title'    => Text::sprintf('COM_JOOMGALLERY_TASK_TITLE_GENERATED', $shortRef),
        'type'     => 'joomgalleryTask.recreateImage',
        'taskid'   => $scheduler_id,
        'state'    => 1,
        'access'   => 1,
        'priority' => 2,
        'note'     => '',
        'queue'    => implode(',', $pks),
        'params'   => json_encode(
            [
              'type'  => $type,
              'parallel_limit' => 1,
            ]
        ),
      ];

      if($taskModel->save($taskData))
      {
        $newTaskId = $taskModel->getState('task.id');

        if(empty($newTaskId))
        {
          $newTaskId = $taskModel->getTable()->id;
        }

        $this->setMessage(Text::_('COM_JOOMGALLERY_TASK_CREATED_SUCCESSFULLY'));
        $this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=images&newTaskId=' . $newTaskId, false));
      }
      else
      {
        $this->setMessage($taskModel->getError(), 'error');
        $this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=images', false));
      }
    }
    catch(\Exception $e)
    {
      $this->component->addLog($e->getMessage(), 'warning', 'jerror');
      $this->setMessage($e->getMessage(), 'warning');
      $this->setRedirect(Route::_('index.php?option=' . $this->option . '&view=images', false));
    }
  }

  /**
   * Proxy for getModel.
   *
   * @param   string  $name    Optional. Model name
   * @param   string  $prefix  Optional. Class prefix
   * @param   array   $config  Optional. Configuration array for model
   *
   * @return  object  The Model
   *
   * @since   4.0.0
   */
  public function getModel($name = 'Image', $prefix = 'Administrator', $config = [])
  {
    return parent::getModel($name, $prefix, ['ignore_request' => true]);
  }

  /**
   * Method to save the submitted ordering values for records via AJAX.
   *
   * @return  void
   *
   * @since   4.0.0
   * @throws  \Exception
   */
  public function saveOrderAjax()
  {
    // Get the input
    $input = Factory::getApplication()->input;
    $pks   = $input->post->get('cid', [], 'array');
    $order = $input->post->get('order', [], 'array');

    // Sanitize the input
    ArrayHelper::toInteger($pks);
    ArrayHelper::toInteger($order);

    // Get the model
    $model = $this->getModel();

    // Save the ordering
    $return = $model->saveorder($pks, $order);

    if($return)
    {
      echo '1';
    }

    // Close the application
    Factory::getApplication()->close();
  }

  /**
   * Method to change the state of a list of items
   *
   * @param   string  $type  Name of the state to be changed
   *
   * @return  void
   *
   * @since   4.0
   */
  protected function changeState($type)
  {
    // Check for request forgeries
    $this->checkToken();

    // Get items to publish from the request.
    $cid  = $this->input->get('cid', [], 'array');
    $task = $this->getTask();

    switch($type)
    {
      case 'feature':
        $data = ['featured' => 1, 'unfeatured' => 0];
        $msgs = ['FEATURING', 'FEATURED', 'UNFEATURED', '', ''];
          break;

      case 'approve':
        $data = ['approved' => 1, 'unapproved' => 0];
        $msgs = ['APPROVING', 'APPROVED', 'UNAPPROVED', '', ''];
          break;

      case 'publish':
      default:
        $data = ['publish' => 1, 'unpublish' => 0, 'archive' => 2, 'trash' => -2, 'report' => -3];
        $msgs = ['PUBLISHING', 'PUBLISHED', 'UNPUBLISHED', 'ARCHIVED', 'TRASHED'];
          break;
    }

    $value = ArrayHelper::getValue($data, $task, 0, 'int');

    if(empty($cid))
    {
      $this->app->getLogger()->warning(Text::_($this->text_prefix . '_NO_ITEM_SELECTED'), ['image' => 'jerror']);
      // ToDo Manuel: Fix array to string conversion
      $this->component->addLog(Text::_($this->text_prefix . '_NO_ITEM_SELECTED' . ['image' => 'jerror']), 'warning', 'jerror');
    }
    else
    {
      // Get the model.
      $model = $this->getModel();

      // Make sure the item ids are integers
      $cid = ArrayHelper::toInteger($cid);

      // Change the state of the items.
      try
      {
        if($model->changeState($cid, $type, $value) === false)
        {
          // The model already queued the permission or checkout warning.
          // Do not report a successful state change when the operation was aborted.
        $this->setRedirect(
            Route::_(
                'index.php?option=' . $this->option . '&view=' . $this->view_list
                  . $this->getRedirectToListAppend(),
                false
            )
        );

          return;
        }

        $errors = $model->getErrors();
        $ntext  = null;

        if($value === 1)
        {
          if($errors)
          {
            $this->app->enqueueMessage(Text::plural($this->text_prefix . '_N_ITEMS_FAILED_' . $msgs[0], \count($cid)), 'error');
            $this->component->addLog(Text::plural($this->text_prefix . '_N_ITEMS_FAILED_' . $msgs[0], \count($cid)), 'error', 'jerror');
          }
          else
          {
            $ntext = $this->text_prefix . '_N_ITEMS_' . $msgs[1];
          }
        }
        elseif($value === 0)
        {
          $ntext = $this->text_prefix . '_N_ITEMS_' . $msgs[2];
        }
        elseif($value === 2)
        {
          $ntext = $this->text_prefix . '_N_ITEMS_' . $msgs[3];
        }
        else
        {
          $ntext = $this->text_prefix . '_N_ITEMS_' . $msgs[4];
        }

        if(\count($cid))
        {
          $this->setMessage(Text::plural($ntext, \count($cid)));
        }
      }
      catch(\Exception $e)
      {
        $this->component->addLog($e->getMessage(), 'warning', 'jerror');
        $this->setMessage($e->getMessage(), 'error');
      }
    }

    $this->setRedirect(
        Route::_(
            'index.php?option=' . $this->option . '&view=' . $this->view_list
            . $this->getRedirectToListAppend(),
            false
        )
    );
  }
}
