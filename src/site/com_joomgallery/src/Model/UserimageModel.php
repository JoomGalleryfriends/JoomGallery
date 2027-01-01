<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Site\Model;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Model\ImageModel as AdminImageModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\User\CurrentUserInterface;
use Joomla\Database\DatabaseInterface;

/**
 * Model to handle an image form.
 *
 * @package JoomGallery
 * @since   4.2.0
 */
class UserimageModel extends AdminImageModel
{
  /**
   * Item type
   *
   * @access  protected
   * @var     string
   * @since   4.2.0
   */
  protected $type = 'image';

  /**
   * Method to auto-populate the model state.
   *
   * Note. Calling getState in this method will result in recursion.
   *
   * @return  void
   *
   * @throws  \Exception
   * @since   4.2.0
   */
  protected function populateState()
  {
    // Load state from the request userState on edit or from the passed variable on default
    $id = $this->app->input->getInt('id', null);

    if($id)
    {
      $this->app->setUserState('com_joomgallery.edit.image.id', $id);
    }
    else
    {
      $id = (int) $this->app->getUserState('com_joomgallery.edit.image.id', null);
    }

    if(\is_null($id))
    {
      throw new \Exception('No ID provided to the model!', 500);
    }

    $return = $this->app->input->get('return', '', 'base64');
    $this->setState('return_page', base64_decode($return));

    $this->setState('image.id', $id);

    $this->loadComponentParams($id);
  }

  /**
   * Method to get an object.
   *
   * @param   integer   $id  The id of the object to get.
   *
   * @return  object|bool Object on success, false on failure.
   *
   * @since   4.2.0
   *
   * @throws  \Exception
   */
  public function getItem($id = null): object|bool
  {
    return parent::getItem($id);
  }

  /**
   * Load an image the current visitor may view and replace.
   *
   * @param   int  $id  Image ID from the request.
   *
   * @return  object|null  Authorized image, or null if unavailable.
   *
   * @since   4.5.0
   */
  public function getReplaceableImage(int $id): ?object
  {
    if($id <= 0)
    {
      return null;
    }

    try
    {
      $image = $this->getItem($id);

      if($image && (int) $image->id === $id && $this->canEdit($image) && $this->canReadThumbnailSource($image))
      {
        return $image;
      }
    }
    catch (\Exception $e)
    {
      // An unavailable record or failed authorization check must never disclose form data.
    }

    return null;
  }

  /**
   * Method to get the profile form.
   *
   * The base form is loaded from XML
   *
   * @param   array     $data      An optional array of data for the form to interogate.
   * @param   bool   $loadData  True if the form is to load its own data (default case), false if not.
   *
   * @return  Form|CurrentUserInterface|false    A Form object on success, false on failure
   *
   * @throws \Exception
   * @since   4.2.0
   */
  public function getForm($data = [], $loadData = true): Form|CurrentUserInterface|false
  {
    // Get the form.
    $form = $this->loadForm(
        $this->typeAlias,
        'userimage',
        ['control' => 'jform', 'load_data' => $loadData]
    );


    if(empty($form))
    {
      return false;
    }

    // These fields are displayed for information and must not be submitted as edits.
    foreach(array_merge(self::READONLY_IMAGE_FIELDS, ['catid_disabled', 'replacetype_disabled']) as $field)
    {
      $form->setFieldAttribute($field, 'filter', 'unset');
    }

    // Only component managers/admins and the current owner may transfer ownership.
    $id = (int) $this->getState('image.id', $this->app->getInput()->getInt('id', 0));

    if(!$this->canChangeCreatedBy($id))
    {
      // Keep the owner visible, but prevent changes in both the UI and submitted data.
      $form->setFieldAttribute('created_by', 'disabled', 'true');
      $form->setFieldAttribute('created_by', 'filter', 'unset');
    }

    return $form;
  }

  /**
   * Method to get the data that should be injected in the form.
   *
   * @return  \Joomla\CMS\Object\CMSObject|\stdClass|array  The default data is an empty array.
   *
   * @since   4.2.0
   */
  protected function loadFormData(): \Joomla\CMS\Object\CMSObject|\stdClass|array
  {
    $data = parent::loadFormData();
    $id   = (int) $this->getState('image.id', 0);

    // Reload and validation requests may have stored submitted form data in
    // the session. Do not display a rejected ownership change on the form.
    if($id > 0 && !$this->canChangeCreatedBy($id))
    {
      $item = $this->getItem($id);

      if($item)
      {
        if(\is_array($data))
        {
          $data['created_by'] = (int) $item->created_by;
        }
        else
        {
          $data->created_by = (int) $item->created_by;
        }
      }
    }

    return $data;
  }

  /**
   * Prepare the frontend userimage form.
   *
   * Image custom fields use the com_joomgallery.image content context. The
   * Fields helper therefore sets the category refresh task to image.reload.
   * Override only the reload controller after the plugins have prepared the
   * form, so the same userimage form is used when the category changes.
   *
   * @param   Form    $form   Form instance
   * @param   mixed   $data   Form data
   * @param   string  $group  Plugin group
   *
   * @return  void
   *
   * @since   4.4.0
   */
  protected function preprocessForm(Form $form, $data, $group = 'joomgallery')
  {
    parent::preprocessForm($form, $data, $group);

    if($form->getField('catid'))
    {
      $form->setFieldAttribute('catid', 'refresh-section', 'userimage');
    }
  }

  /**
   * Get the return URL.
   *
   * @return  string  The return URL.
   *
   * @since   4.2.0
   */
  public function getReturnPage(): string
  {
    return base64_encode($this->getState('return_page', ''));
  }


  /**
   * Method to get the title of the category by category id
   *
   * @param   integer   $id  The id of the primary key.
   *
   * @return  string
   *
   * @throws \Exception
   * @since   4.2.0
   */
  public function categoryTitle(int $id): string
  {
    $categoryTitle = '%';

    try
    {
      $db = Factory::getContainer()->get(DatabaseInterface::class);

      // Check number of records in tables
      $query = $db->createQuery()
        ->select('title')
        ->from($db->quoteName(_JOOM_TABLE_CATEGORIES))
        ->where($db->quoteName('id') . ' = ' . (int) $id);

      $db->setQuery($query);
      $item = $db->loadObject();

      if(!empty($item->title))
      {
        $categoryTitle = $item->title;
      }
    }
    catch(\RuntimeException $e)
    {
      Factory::getApplication()->enqueueMessage('categoryTitle-Error: ' . $e->getMessage(), 'error');

      return false;
    }

    return $categoryTitle;
  }

  /**
   * Get the most recent error message.
   * Eiter generated in model or written to component
   *
   * @param   integer   $i  Option error index.
   * @param   boolean   $toString  Indicates if Exception objects should return their error message.
   *
   * @return  string   Error message
   *
   * @since   1.7.0
   *
   * @deprecated  3.1.4 will be removed in 6.0
   *              Will be removed without replacement
   *              Catch thrown Exceptions instead of getError
   */
  public function getError($i = null, $toString = true)
  {
    // 2025.10.04: user images checkin does not find error message in model !manuel!
    $error = parent::getError($i, $toString);

    // error saved by $this->component->setError(...)
    if(empty($error))
    {
      $error = $this->component->getError(true);
    }

    return $error;
  }
}
