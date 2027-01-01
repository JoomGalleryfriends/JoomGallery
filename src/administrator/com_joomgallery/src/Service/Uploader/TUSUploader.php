<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Service\Uploader;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Service\Uploader\Uploader as BaseUploader;
use Joomgallery\Component\Joomgallery\Administrator\Service\Uploader\UploaderInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

/**
 * Uploader helper class (TUS Upload)
 *
 * @since  4.0.0
 */
class TUSUploader extends BaseUploader implements UploaderInterface
{
  protected $src_name;
  protected $src_size;
  protected $src_tmp;
  protected $src_file;

  private array $uploadMetadata = [];

  /**
   * Constructor
   *
   * @param   bool   $multiple     True, if it is a multiple upload  (default: false)
   * @param   bool   $async        True, if it is a asynchronous upload  (default: false)
   *
   * @return  void
   *
   * @since   4.0.0
   */
  public function __construct($multiple = false, $async = false)
  {
    parent::__construct($multiple, $async);

    $this->component->createTusServer();
  }

  /**
   * Method to retrieve an uploaded image. Step 1.
   * (check upload, check user upload limit, create filename, onJoomBeforeUpload)
   *
   * @param   array    $data        Form data (as reference)
   * @param   bool     $filename    True, if the filename has to be created (default: True)
   *
   * @return  bool     True on success, false otherwise
   *
   * @since  4.0.0
   */
  public function retrieveImage(&$data, $filename = true): bool
  {
    $user = Factory::getUser();

    if(isset($this->src_file))
    {
      throw new \LogicException('The previous staged upload has not been cleaned up');
    }

    $server = $this->component->getTusServer();
    $uuid   = $data['uuid'];
    $server->loadUpload($uuid);
    $catid   = (int) ($data['catid'] ?? 0);
    $imageid = (int) ($data['id'] ?? 0);
    $source  = $server->getCompletedUploadPath($catid, $imageid);

    // Check for upload error codes
    if(\array_key_exists('error', $data) && $data['error'] > 0)
    {
      $this->component->addDebug($this->checkError($data['error']));
      $this->component->addLog($this->checkError($data['error']), 'error', 'jerror');
      $this->error = true;

      return false;
    }

    // Get number of max uploaded images of the current user in the timespan
    $counter       = $this->getImageNumber($user->id);
    $maxuserimages = $this->component->getConfig()->get('jg_maxuserimage');
    $is_site       = $this->app->isClient('site');

    // Check if user already exceeds its upload limit
    if($is_site && $counter > ($maxuserimages - 1) && $user->id)
    {
      $timespan  = $this->component->getConfig()->get('jg_maxuserimage_timespan');
      $debugtext = Text::sprintf('COM_JOOMGALLERY_UPLOAD_NEW_IMAGE_LIMIT_REACHED', $maxuserimages . ' ' . Text::plural('COM_JOOMGALLERY_UPLOAD_NEW_IMAGE_LIMIT_REACHED_IMAGE', $maxuserimages));

      if($timespan > 0)
      {
        $debugtext .= ' ' . Text::sprintf('COM_JOOMGALLERY_UPLOAD_OUTPUT_IMAGES_LIMIT_DAYS', $timespan . ' ' . Text::plural('COM_JOOMGALLERY_UPLOAD_NEW_IMAGE_LIMIT_DAYS', $timespan));
      }

      $this->component->addDebug($debugtext);

      return false;
    }

    $this->src_name = (string) $server->getMetaDataValue('name');
    $this->src_size = (int) $server->getMetaDataValue('size');
    $this->src_tmp  = $source;

    $this->component->createFilesystem();
    $extension = strtolower($this->component->getFilesystem()->getExt($this->src_name));
    $image     = @getimagesize($source);
    $type      = $image[2] ?? 0;

    // Check the file signature and preserve recognized aliases for the detected type.
    $extensions = match($type)
    {
      IMAGETYPE_JPEG => ['jpg', 'jpeg', 'jpe'],
      IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM => ['tif', 'tiff'],
      IMAGETYPE_JPC => ['jpc', 'j2k', 'j2c'],
      0 => [],
      default => [image_type_to_extension($type, false)],
    };

    if(!\in_array($extension, $extensions, true))
    {
      $message = Text::_('COM_JOOMGALLERY_ERROR_INVALID_IMAGEFILE');
      $this->component->addDebug($message);
      $this->component->addLog($message, 'error', 'jerror');
      $this->error = true;

      return false;
    }

    // Keep display metadata in memory because the server retires the sidecar on handoff.
    $metadata = [
      'title'       => $server->getMetaDataValue('jtitle'),
      'description' => $server->getMetaDataValue('jdescription'),
      'author'      => $server->getMetaDataValue('jauthor'),
    ];

    // Keep the configured format and size checks, filename generation and upload event.
    if(!parent::retrieveImage($data, $filename))
    {
      return false;
    }

    $this->src_file       = $server->stageCompletedUpload($uuid, $catid, $imageid, $extension);
    $this->uploadMetadata = $metadata;
    $this->src_tmp        = null;
    $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_UPLOAD_COMPLETE', $this->src_size / 1000));

    return true;
  }

  /**
   * Override form data with image metadata
   * according to configuration. Step 2.
   *
   * @param   array   $data     The form data (as a reference)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   1.5.7
   */
  public function overrideData(&$data): bool
  {
    // Get upload date
    if(empty($data['date']) || strpos($data['date'], '1900-01-01') !== false)
    {
      $data['date'] = date('Y-m-d H:i:s');
    }

    foreach($this->uploadMetadata as $field => $value)
    {
      if($value)
      {
        $data[$field] = $value;

        if($field === 'title')
        {
          $data['alias'] = $value;
        }
      }
    }

    // Override form data with image metadata
    return parent::overrideData($data);
  }

  /**
   * Remove only the processing file handed off to this uploader and its empty directory.
   *
   * @since  4.5.0
   */
  public function deleteTmp(): bool
  {
    if(!isset($this->src_file))
    {
      return true;
    }

    $file      = $this->src_file;
    $directory = \dirname($file);

    if((is_file($file) || is_link($file)) && !@unlink($file))
    {
      return false;
    }

    if(is_dir($directory) && !@rmdir($directory))
    {
      return false;
    }

    $this->src_file       = null;
    $this->uploadMetadata = [];

    return true;
  }

  /**
   * Analyses an error code and returns its text
   *
   * @param   int     $uploaderror  The errorcode
   *
   * @return  string  The error message
   *
   * @since   4.0.0
   */
  public function checkError($uploaderror): string
  {
    // Common PHP errors
    $uploadErrors = [
      1 => Text::_('COM_JOOMGALLERY_ERROR_TUS_MAXFILESIZE'),
      2 => Text::_('COM_JOOMGALLERY_ERROR_FILE_PARTLY_UPLOADED'),
      3 => Text::_('COM_JOOMGALLERY_ERROR_FILE_NOT_UPLOADED'),
    ];

    if(\in_array($uploaderror, $uploadErrors))
    {
      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CODE', $uploadErrors[$uploaderror]), 'error', 'jerror');

      return Text::sprintf('COM_JOOMGALLERY_ERROR_CODE', $uploadErrors[$uploaderror]);
    }


      $this->component->addLog(Text::sprintf('COM_JOOMGALLERY_ERROR_CODE', Text::_('COM_JOOMGALLERY_ERROR_UNKNOWN')), 'error', 'jerror');

      return Text::sprintf('COM_JOOMGALLERY_ERROR_CODE', Text::_('COM_JOOMGALLERY_ERROR_UNKNOWN'));
  }

  /**
   * Detect if there is an image uploaded
   *
   * @param   array    $data      Form data
   *
   * @return  bool     True if file is detected, false otherwise
   *
   * @since   4.0.0
   */
  public function isImgUploaded($data): bool
  {
    if(isset($data['uuid']) && !empty($data['uuid']))
    {
      // Load tus upload
      $uuid = $data['uuid'];
      $this->component->getTusServer()->loadUpload($uuid);

      return $this->component->getTusServer()->getMetaDataValue('isfinal');
    }


      return false;
  }
}
