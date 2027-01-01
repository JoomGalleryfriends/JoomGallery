<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Site\View\Image;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\View\Image\RawView as AdminRawView;
use Joomgallery\Component\Joomgallery\Site\Model\ImageModel;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

/**
 * Raw view class for a single Image.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class RawView extends AdminRawView
{
  /**
   * The media object
   *
   * @var  \stdClass
   */
  protected $item;

  /**
   * Normalize original aliases before checking the requested variant.
   *
   * @param   string  $type  Requested image type.
   *
   * @return  string  Canonical delivery image type.
   *
   * @since   4.5.0
   */
  protected function normalizeDeliveryType(string $type): string
  {
    return \in_array(strtolower($type), ['orig', 'original'], true) ? 'original' : $type;
  }

  /**
   * Apply the effective download policy to any response that would deliver the original.
   *
   * @param   object|null  $image    Stored image, or null for the placeholder.
   * @param   string       $type     Delivery image type.
   * @param   string       $path     Resolved file path.
   * @param   object       $options  Processing options for the response.
   *
   * @return  bool  True if this variant can be delivered.
   *
   * @since   4.5.0
   */
  protected function prepareDelivery(?object $image, string $type, string $path, object $options): bool
  {
    if(!$image || ($type !== 'original' && !$this->isOriginalImagePath($image, $path)))
    {
      return true;
    }

    // Path resolution can load the default config, so reload the image's effective settings.
    $this->component->createConfig('com_joomgallery.image', (int) $image->id);
    $config = $this->component->getConfig();

    if((int) $config->get('jg_download', 0) !== 1 || !\in_array((int) $config->get('jg_downloadfile', -1), [1, 2], true))
    {
      return false;
    }

    $options->forceWatermark = (int) $config->get('jg_downloadwithwatermark', 1) !== 0;

    return true;
  }

  /**
   * Postprocessing the image after retrieving the image resource
   *
   * @param   \stdClass    $file_info    Object with file information
   * @param   resource     $resource     Image resource
   * @param   string       $imagetype    Type of image (original, detail, thumbnail, ...)
   * @param   null|object  $options      Additional options for post processing
   *
   * @return  bool       True on success, false otherwise
   */
  public function ppImage(&$file_info, &$resource, $imagetype, $options = null)
  {
    $config = $this->component->getConfig();
    $params = new Registry();

    foreach((array) $config->get('jg_dynamicprocessing', []) as $row)
    {
      if(strcasecmp((string) ($row->jg_imgtypename ?? ''), $imagetype) === 0)
      {
        $params = new Registry($row);

        break;
      }
    }

    $dynamic   = (bool) $params->get('jg_imgtype', 0);
    $orient    = $dynamic && (int) $params->get('jg_imgtypeorinet', 0) === 1;
    $resize    = $dynamic && $params->get('jg_imgtyperesize', 0) > 0;
    $watermark = !empty($options->forceWatermark)
      || ($dynamic && (int) $params->get('jg_imgtypewatermark', 0) === 1 && $config->get('jg_dynamic_watermark', 0));

    if($orient || $resize || $watermark)
    {
      // Create the IMGtools service
      $this->component->createIMGtools($this->component->getConfig()->get('jg_imgprocessor'));

      // Read image resource
      if(!$this->component->getIMGtools()->read($resource, true))
      {
        // Destroy the IMGtools service
        $this->component->delIMGtools();

        // Put an error
        $this->component->addError(Text::sprintf('COM_JOOMGALLERY_ERROR_DYNAMIC_IMAGE_PROCESSING', 'Reading image resource', $file_info->filename));

        return false;
      }

      // Do we need to auto orient?
      if($orient)
      {
        // Yes
        if(!$this->component->getIMGtools()->orient())
        {
          // Destroy the IMGtools service
          $this->component->delIMGtools();

          // Put an error
          $this->component->addError(Text::sprintf('COM_JOOMGALLERY_ERROR_DYNAMIC_IMAGE_PROCESSING', 'Auto orienting', $file_info->filename));

          return false;
        }
      }

      // Need for resize?
      if($resize)
      {
        // Yes
        if(!$this->component->getIMGtools()->resize(
            $params->get('jg_imgtyperesize', 3),
            $params->get('jg_imgtypewidth', 5000),
            $params->get('jg_imgtypeheight', 5000),
            $params->get('jg_cropposition', 2),
            $params->get('jg_imgtypesharpen', 0)
        )
          )
        {
          // Destroy the IMGtools service
          $this->component->delIMGtools();

          // Put an error
          $this->component->addError(Text::sprintf('COM_JOOMGALLERY_ERROR_DYNAMIC_IMAGE_PROCESSING', 'Resizing image', $file_info->filename));

          return false;
        }
      }

      // Need for watermarking?
      if($watermark)
      {
        // Yes
        if(!$this->component->getIMGtools()->watermark(
            JPATH_ROOT . \DIRECTORY_SEPARATOR . $this->component->getConfig()->get('jg_wmfile'),
            $params->get('jg_imgtypewtmsettings.jg_watermarkpos', 9),
            $params->get('jg_imgtypewtmsettings.jg_watermarkzoom', 0),
            $params->get('jg_imgtypewtmsettings.jg_watermarksize', 15),
            $params->get('jg_imgtypewtmsettings.jg_watermarkopacity', 80)
        )
          )
        {
          // Destroy the IMGtools service
          $this->component->delIMGtools();

          // Put an error
          $this->component->addError(Text::sprintf('COM_JOOMGALLERY_ERROR_DYNAMIC_IMAGE_PROCESSING', 'Watermarking image', $file_info->filename));

          return false;
        }
      }

      $img_string = $this->component->getIMGtools()->stream($params->get('jg_imgtypequality', 100), false);
      $this->component->delIMGtools();
      $new_size = $img_string !== '' ? @getimagesizefromstring($img_string) : false;

      if($new_size === false)
      {
        return false;
      }

      // Send only the successfully processed image, including for base64 responses.
      $stream = fopen('php://temp', 'r+');

      if($stream === false)
      {
        return false;
      }

      if(fwrite($stream, $img_string) !== \strlen($img_string) || !rewind($stream))
      {
        fclose($stream);

        return false;
      }

      if(\is_resource($resource))
      {
        fclose($resource);
      }

      // Override file info
      $file_info->width     = $new_size[0];
      $file_info->height    = $new_size[1];
      $file_info->size      = \strlen($img_string);
      $file_info->mime_type = $new_size['mime'];

      // Override new, processed resource
      $resource = $stream;
    }

    return true;
  }

  /**
   * Check access to this image
   *
   * @param   int     $id    Image id
   * @param   string  $type  Imagetype
   *
   * @return   bool    True on success, false otherwise
   */
  protected function access($id, $type = 'thumbnail')
  {
    if($id === 'null') return true;

    $access = true;

    /** @var ImageModel $model */
    $model = $this->getModel();

    try
    {
      $this->item = $model->getItem($id);

      if(!$this->item || (int) $this->item->id !== (int) $id)
      {
        return false;
      }
    }
    catch (\Exception $e)
    {
      return false;
    }

    $user   = $this->getCurrentUser();
    $userId = (int) $user->id;

    // Only authenticated owners qualify for the thumbnail preview exception.
    if($type === 'thumbnail' && !$user->guest && $userId > 0 && (int) $this->item->created_by === $userId)
    {
      return true;
    }

    // Check if category is protected?
    if($model->getCategoryProtected())
    {
      $access = false;
    }

    // Check published state
    if(!$model->getCategoryPublished() || $this->item->published !== 1 || $this->item->approved !== 1)
    {
      $access = false;
    }

    // Check access view level
    if(!$model->getCategoryAccess() || !\in_array($this->item->access, $user->getAuthorisedViewLevels()))
    {
      $access = false;
    }

    return $access;
  }
}
