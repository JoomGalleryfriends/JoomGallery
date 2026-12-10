<?php

/**
 ******************************************************************************************
 **   @package    com_joomgallery                                                        **
 **   @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>                 **
 **   @copyright  2008 - 2025  JoomGallery::ProjectTeam                                  **
 **   @license    GNU General Public License version 3 or later                          **
 *****************************************************************************************/

namespace Joomgallery\Component\Joomgallery\Administrator\Service\IMGtools;

// No direct access
\defined('_JEXEC') or die;

use \Joomla\CMS\Language\Text;
use \Joomla\Filesystem\Path;

/**
 * Image processing with the PHP extension "imagick".
 *
 * Uses the same command collection as IMtools (which builds ImageMagick
 * command line options), but instead of calling the ImageMagick binary
 * with exec(), the collected commands are applied with the Imagick class.
 * No exec() and no ImageMagick executable is needed.
 *
 * @since  4.4.4
 */
class IMKtools extends IMtools
{
  /**
   * Path to the watermark file
   *
   * @var string
   */
  protected $wtm_path = '';

  /**
   * Opacity of the watermark in percent
   *
   * @var int
   */
  protected $wtm_opacity = 100;

  /**
   * Type of the watermark file
   *
   * @var string
   */
  protected $wtm_type = '';

  /**
   * Watermark settings
   *
   * @var array
   */
  protected $wtm_imginfo = [];

  /**
   * Version notes
   *
   * @return  false|string  Version string on success false otherwise
   *
   * @since   4.4.4
   */
  public function version()
  {
    if(!\extension_loaded('imagick') || !class_exists('\Imagick'))
    {
      return false;
    }

    $v = \Imagick::getVersion();

    return trim(str_replace(['Version: ', ' https://imagemagick.org', ' http://www.imagemagick.org'], '', $v['versionString']));
  }

  /**
   * Add information of currently used image processor to debug output
   *
   * @return  void
   *
   * @since   4.4.4
   */
  public function info(): void
  {
    if($version = $this->version())
    {
      $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_USED_PROCESSOR', $version));

      return;
    }

    $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_IMAGICK_NOTFOUND'));
  }

  /**
   * Read image from file or image string (stream)
   *
   * @param   string|resource  $file        Path to source file or image string or resource
   * @param   bool             $is_stream   True if $src is image string (stream) (default: false)
   * @param   bool             $base64      True if input string is base64 decoded (default: false)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   4.4.4
   */
  public function read($file, $is_stream = false, $base64 = false): bool
  {
    // Reset commands
    $this->commands = [];

    if(!($version = $this->version()))
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_IMAGICK_NOTFOUND'));

      return false;
    }

    // Prepare input string
    if(!$is_stream)
    {
      $file = Path::clean($file);

      if(!file_exists($file))
      {
        $file = Path::clean(JPATH_ROOT . \DIRECTORY_SEPARATOR . $file);
      }
    }

    if($is_stream && $base64)
    {
      $file = base64_decode($file);
    }

    // Analysis and validation of the source image
    if($this->analyse($file, $is_stream) == false)
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_ERROR_INVALID_IMAGEFILE'));
      $this->component->addLog(Text::_('COM_JOOMGALLERY_ERROR_INVALID_IMAGEFILE'), 'error', 'jerror');

      return false;
    }

    // Store source file
    $this->src_file = $file;

    if(!$this->keep_anim)
    {
      $this->res_imginfo['frames'] = 1;
    }

    // Delete all metadata, if needed
    if(!$this->keep_metadata)
    {
      $this->commands['strip'] = ' -strip';
    }

    $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_USED_PROCESSOR', $version));

    return true;
  }

  /**
   * Write image to file
   *
   * @param   string  $file     Path to destination file
   * @param   int     $quality  Quality of the resized image (1-100, default: 100)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   4.4.4
   */
  public function write($file, $quality = 100): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Define image type to write
    $path_parts = pathinfo($file);
    $type       = isset($path_parts['extension']) ? strtoupper($path_parts['extension']) : '';

    $this->dst_type = $type ? $type : $this->src_type;

    // Create destination file path
    if(strpos($file, JPATH_ROOT) === false)
    {
      $file = JPATH_ROOT . '/' . $file;
    }
    $file = Path::clean($file);

    // Set output quality
    $this->commands['quality'] = ' -quality "' . $quality . '"';

    // Rotate image, if needed (use auto-orient command)
    if($this->auto_orient)
    {
      $this->commands['auto-orient'] = ' -auto-orient';

      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_AUTOORIENT_IMAGE'));
    }

    if($this->auto_orient && $this->method == 3)
    {
      $this->commands['repage'] = ' +repage';
    }

    // Delete all metadata, if needed
    if(!$this->keep_metadata)
    {
      $this->commands['strip'] = ' -strip';
    }

    // Apply the commands with Imagick
    $filecheck = false;

    try
    {
      $this->process($this->src_file, $file);

      $filecheck = $this->checkValidImage($file);
    }
    catch(\Throwable $e)
    {
      $this->component->addDebug('Imagick: ' . $e->getMessage());
      $this->component->addLog('Imagick: ' . $e->getMessage(), 'error', 'jerror');
    }

    // Remove '[0]' from src_file
    $this->src_file = str_replace('[0]', '', $this->src_file);

    if(!$filecheck)
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_OUTPUT_IMAGE'));
      $this->rollback($this->src_file, $file);

      return false;
    }

    // If there is watermarking perform this last
    $wtm_files = ['dst_file' => '', 'wtm_file' => ''];

    if($this->watermarking)
    {
      $wtm_files = $this->execWatermarking($file, $file);

      if(!$wtm_files || !is_file(Path::clean($wtm_files['dst_file'])))
      {
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARKING'));
        $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARKING'), 'error', 'jerror');

        return false;
      }

      $this->src_file = $wtm_files['dst_file'];
    }

    // Debugoutput: success
    $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_MANIPULATION_SUCCESSFUL'));

    // Clean up working area (frames and imginfo)
    $this->clearVariables();

    return true;
  }

  /**
   * Get supported image types
   *
   * @return  array   list of supported image types (uppercase)
   *
   * @since   4.4.4
   */
  public function getTypes(): array
  {
    if(!$this->version())
    {
      return [];
    }

    return array_values(array_unique(array_map('strtoupper', \Imagick::queryFormats())));
  }

  /**
   * Watermarking an image and store it to the given path.
   *
   * @param   string   $src_file   File to be watermarked (default: $this->src_file)
   * @param   string   $dst_file   Path where the watermarked file is stored (default: temp-file creation)
   *
   * @return  mixed   Paths to the created files on success, false otherwise
   *
   * @since   4.4.4
   */
  protected function execWatermarking($src_file = false, $dst_file = false)
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    if(!$src_file)
    {
      $src_file = $this->src_file;
    }

    if(!$dst_file)
    {
      $dst_file = $this->app->get('tmp_path') . '/tmp_wtm_img_' . $this->rndNumber . '.' . strtolower($this->src_type);
    }

    $src_file = Path::clean($src_file);
    $dst_file = Path::clean($dst_file);

    // Prepare working area (imginfo)
    $this->src_imginfo = $this->wtm_imginfo['imginfo'];

    // Generate information about dimension and position of watermark
    $position = $this->getWatermarkingInfo($this->res_imginfo, $this->wtm_imginfo['wtm_pos'], $this->wtm_imginfo['wtm_resize'], $this->wtm_imginfo['wtm_newSize']);

    try
    {
      $img = new \Imagick($src_file);
      $wtm = new \Imagick($this->wtm_path . '[0]');

      $wtm->resizeImage((int) $this->dst_imginfo['width'], (int) $this->dst_imginfo['height'], \Imagick::FILTER_LANCZOS, 1, true);

      if($this->wtm_opacity < 100)
      {
        $wtm->setImageAlphaChannel(\Imagick::ALPHACHANNEL_SET);
        $wtm->evaluateImage(\Imagick::EVALUATE_MULTIPLY, $this->wtm_opacity / 100, \Imagick::CHANNEL_ALPHA);
      }

      if($this->res_imginfo['animation'] && $this->keep_anim && $this->dst_type == 'GIF')
      {
        $img = $img->coalesceImages();

        foreach($img as $frame)
        {
          $frame->compositeImage($wtm, \Imagick::COMPOSITE_OVER, (int) $position[0], (int) $position[1]);
        }

        $img = $img->deconstructImages();
        $img->writeImages($dst_file, true);
      }
      else
      {
        $img->compositeImage($wtm, \Imagick::COMPOSITE_OVER, (int) $position[0], (int) $position[1]);
        $img->writeImage($dst_file);
      }

      $img->clear();
      $wtm->clear();
    }
    catch(\Throwable $e)
    {
      $this->component->addDebug('Imagick: ' . $e->getMessage());
      $this->component->addLog('Imagick: ' . $e->getMessage(), 'error', 'jerror');
      $this->rollback($this->src_file, $dst_file);

      return false;
    }

    if(!$this->checkValidImage($dst_file))
    {
      $this->rollback($this->src_file, $dst_file);

      return false;
    }

    return ['dst_file' => $dst_file, 'wtm_file' => ''];
  }

  /**
   * Add watermark to an image (stores the settings, the watermark is applied in write())
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   4.4.4
   */
  public function watermark($wtm_file, $wtm_pos, $wtm_resize, $wtm_newSize, $opacity): bool
  {
    if(!parent::watermark($wtm_file, $wtm_pos, $wtm_resize, $wtm_newSize, $opacity))
    {
      return false;
    }

    // Remember path and opacity (parent stored them in shell command strings only)
    $wtm_file = Path::clean($wtm_file);

    if(!file_exists($wtm_file))
    {
      $wtm_file = Path::clean(JPATH_ROOT . \DIRECTORY_SEPARATOR . $wtm_file);
    }

    $this->wtm_path    = $wtm_file;
    $this->wtm_opacity = max(0, min(100, (int) $opacity));

    // The shell commands of the parent are not used
    unset($this->commands['wtm-resize'], $this->commands['wtm-pos'], $this->commands['watermark']);

    return true;
  }

  /**
   * Apply the collected commands to the image and write it to a file.
   *
   * @param   string  $src   Source file (can have the suffix [0] for first frame only)
   * @param   string  $dst   Destination file
   *
   * @return  void
   *
   * @since   4.4.4
   */
  protected function process($src, $dst): void
  {
    $img = new \Imagick($src);

    if(isset($this->commands['coalesce']))
    {
      $img = $img->coalesceImages();
    }

    $animated = $img->getNumberImages() > 1;

    // Auto orient (before everything else, like ImageMagick does)
    if(isset($this->commands['auto-orient']))
    {
      foreach($img as $frame)
      {
        $this->orientFrame($frame);
      }
    }

    if(isset($this->commands['repage']))
    {
      foreach($img as $frame)
      {
        $frame->setImagePage(0, 0, 0, 0);
      }
    }

    foreach($img as $frame)
    {
      if(isset($this->commands['strip']))
      {
        $frame->stripImage();
      }

      if(isset($this->commands['rotate']) && preg_match('/-rotate "(-?[\d.]+)"/', $this->commands['rotate'], $m))
      {
        // ImageMagick: negative value = anticlockwise / Imagick: positive value = clockwise
        $frame->rotateImage(new \ImagickPixel('none'), -1 * (float) $m[1]);
        $frame->setImagePage(0, 0, 0, 0);
      }

      if(isset($this->commands['flip']))
      {
        if(strpos($this->commands['flip'], '-flip') !== false)
        {
          $frame->flipImage();
        }

        if(strpos($this->commands['flip'], '-flop') !== false)
        {
          $frame->flopImage();
        }
      }

      if(isset($this->commands['crop']) && preg_match('/-crop "(\d+)x(\d+)\+(\d+)\+(\d+)"/', $this->commands['crop'], $m))
      {
        $frame->cropImage((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4]);
        $frame->setImagePage(0, 0, 0, 0);
      }

      if(isset($this->commands['resize']) && preg_match('/-resize "(\d+)x(\d+)"/', $this->commands['resize'], $m))
      {
        $frame->resizeImage((int) $m[1], (int) $m[2], \Imagick::FILTER_LANCZOS, 1, true);
        $frame->setImagePage(0, 0, 0, 0);
      }

      if(isset($this->commands['unsharp']) && preg_match('/-unsharp "([\d.]+)x([\d.]+)\+([\d.]+)\+([\d.]+)"/', $this->commands['unsharp'], $m))
      {
        $frame->unsharpMaskImage((float) $m[1], (float) $m[2], (float) $m[3], (float) $m[4]);
      }
    }

    // Output format and quality
    $format = strtolower($this->dst_type);
    $format = ($format == 'jpg') ? 'jpeg' : $format;
    $img->setImageFormat($format);

    $quality = null;

    if(isset($this->commands['quality']) && preg_match('/-quality "(\d+)"/', $this->commands['quality'], $q))
    {
      $quality = (int) $q[1];
    }

    if($quality !== null)
    {
      $img->setImageCompressionQuality($quality);
    }

    if($format == 'jpeg')
    {
      // JPEG has no transparency: flatten on white background
      $img->setImageBackgroundColor(new \ImagickPixel('white'));
      $img = $img->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
      $img->setImageFormat('jpeg');

      if($quality !== null)
      {
        $img->setImageCompressionQuality($quality);
      }

      $animated = false;
    }

    if($animated && $format == 'gif')
    {
      $img = $img->deconstructImages();
      $img->writeImages($dst, true);
    }
    else
    {
      $img->writeImage($dst);
    }

    $img->clear();
  }

  /**
   * Rotate/flip one frame according to its exif orientation and reset the orientation flag.
   *
   * @param   \Imagick  $frame  Image frame
   *
   * @return  void
   *
   * @since   4.4.4
   */
  protected function orientFrame(\Imagick $frame): void
  {
    $bg = new \ImagickPixel('none');

    switch($frame->getImageOrientation())
    {
      case \Imagick::ORIENTATION_TOPRIGHT:
        $frame->flopImage();
        break;
      case \Imagick::ORIENTATION_BOTTOMRIGHT:
        $frame->rotateImage($bg, 180);
        break;
      case \Imagick::ORIENTATION_BOTTOMLEFT:
        $frame->flipImage();
        break;
      case \Imagick::ORIENTATION_LEFTTOP:
        $frame->transposeImage();
        break;
      case \Imagick::ORIENTATION_RIGHTTOP:
        $frame->rotateImage($bg, 90);
        break;
      case \Imagick::ORIENTATION_RIGHTBOTTOM:
        $frame->transverseImage();
        break;
      case \Imagick::ORIENTATION_LEFTBOTTOM:
        $frame->rotateImage($bg, 270);
        break;
      default:
        return;
    }

    $frame->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
    $frame->setImagePage(0, 0, 0, 0);
  }
}
