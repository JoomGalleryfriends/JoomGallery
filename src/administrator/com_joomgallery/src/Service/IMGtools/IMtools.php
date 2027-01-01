<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Service\IMGtools;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Service\IMGtools\IMGtools as BaseIMGtools;
use Joomgallery\Component\Joomgallery\Administrator\Service\IMGtools\IMGtoolsInterface;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Path;

/**
 * IMGtools Class (IM)
 *
 * Provides methods to do image processing and metadata handling
 *
 * Image processor
 * IM: https://imagemagick.org/script/convert.php
 *
 * @package JoomGallery
 *
 * @author  Manuel Häusler (tech.spuur@quickline.ch)
 *
 * @since   3.5.0
 */
class IMtools extends BaseIMGtools implements IMGtoolsInterface
{
  /**
   * Path to the ImageMagick terminal tool if its not a system variable
   * default: ''
   *
   * @var string
   */
  public $impath = '';

  /**
   * Executable and fixed arguments for ImageMagick conversion.
   */
  private array $convertCommand = [];

  /**
   * ImageMagick commands
   *
   * @var array
   */
  public $commands = [];

  /**
   * Resize method (0:noresize,1:height,2:width,3:proportional,4:crop)
   *
   * @var int
   */
  public $method = 0;

  /**
   * True, if image gets watermarked
   *
   * @var bool
   */
  public $watermarking = false;

  /**
   * Random number between 1000 and 9999
   * Used for generating the temp files
   *
   * @var string
   */
  protected $rndNumber = '0';

  /**
   * Constructor
   *
   * @return  void
   *
   * @since   4.0.0
   */
  public function __construct($keep_metadata = false, $keep_anim = false, $impath = '')
  {
    parent::__construct($keep_metadata, $keep_anim);

    $this->impath    = $impath;
    $this->rndNumber = bin2hex(random_bytes(16));
  }

  /**
   * Version notes
   *
   * @return  false|string  Version string on success false otherwise
   *
   * @since   4.0.0
   */
  public function version()
  {
    return $this->discover();
  }

  /**
   * Detect the installed ImageMagick version and set the conversion command prefix.
   *
   * @return  string|false  ImageMagick version string, or false if unavailable.
   *
   * @since   4.5.0
   */
  private function discover()
  {
    $this->convertCommand = [];

    // Prefer ImageMagick 7 and verify the banner before accepting either executable.
    foreach(['magick', 'convert'] as $name)
    {
      $status = $this->runProcess([$this->executable($name), '-version'], $output, 10);

      if($status !== 0 || !preg_match('/^Version:\s+ImageMagick\b/m', $output))
      {
        continue;
      }

      $this->convertCommand = [$this->executable($name)];

      // ImageMagick 7 uses a convert subcommand. ImageMagick 6 uses a standalone executable.
      if($name === 'magick')
      {
        $this->convertCommand[] = 'convert';
      }

      $version = strtok($output, "\r\n");

      return str_replace(['Version: ', ' http://www.imagemagick.org'], ['', ''], $version);
    }

    return false;
  }

  /**
   * Resolve an ImageMagick executable name using the configured binary directory.
   *
   * @param   string  $name  ImageMagick executable name without an extension.
   *
   * @return  string  Executable path or name for lookup on the process PATH.
   *
   * @since   4.5.0
   */
  private function executable(string $name): string
  {
    $directory = trim($this->impath);

    // Let the operating system search PATH when no directory is configured.
    if($directory === '')
    {
      return $name;
    }

    $suffix = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';

    return rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $name . $suffix;
  }

  /**
   * Run an ImageMagick command without a shell and capture its standard output.
   *
   * @param   array        $command  Executable followed by individual arguments.
   * @param   string|null  $output   Receives up to 1 MiB of standard output.
   * @param   int          $timeout  Maximum runtime in seconds before termination.
   *
   * @return  int  Process exit status, or -1 if execution fails or times out.
   *
   * @since   4.5.0
   */
  private function runProcess(array $command, ?string &$output = null, int $timeout = 120): int
  {
    $output = '';

    // Check that PHP can start, monitor and terminate the process.
    if( !\function_exists('proc_open') || !\function_exists('proc_get_status') ||
        !\function_exists('proc_terminate') || !\function_exists('proc_close')
      )
    {
      return -1;
    }

    // Capture stdout in a temporary file so a full pipe cannot stall the process.
    $stdout = tmpfile();

    if($stdout === false)
    {
      return -1;
    }

    $null        = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [0 => ['file', $null, 'r'], 1 => $stdout, 2 => ['file', $null, 'w']];

    try
    {
      // Pass the executable and arguments directly to the process API.
      $process = @proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);

      if(!\is_resource($process))
      {
        return -1;
      }

      // Poll against a monotonic deadline and collect output once the process stops.
      $deadline = hrtime(true) + $timeout * 1000000000;

      try
      {
        do
        {
          $status = proc_get_status($process);

          if(!$status['running'])
          {
            rewind($stdout);
            $output = (string) stream_get_contents($stdout, 1024 * 1024);

            return $status['exitcode'];
          }

          usleep(10000);
        }
        while(hrtime(true) < $deadline);

        // Terminate work that exceeds the deadline before closing the process handle.
        proc_terminate($process, 9);

        return -1;
      }
      finally
      {
        proc_close($process);
      }
    }
    finally
    {
      fclose($stdout);
    }
  }

  /**
   * Run a rendering command and roll back the output if it fails validation.
   *
   * @param   array   $command  ImageMagick executable and rendering arguments.
   * @param   string  $file     Destination image path to validate.
   *
   * @return  bool  True if the command succeeds and produces a valid image.
   *
   * @since   4.5.0
   */
  private function renderImage(array $command, string $file): bool
  {
    // Require both a successful exit and a readable image.
    if($this->runProcess($command) === 0 && $this->checkValidImage($file))
    {
      return true;
    }

    $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_SERVERPROBLEM_EXEC', 'ImageMagick'));
    // Restore a backup or remove incomplete output using the shared image rollback.
    $this->rollback($this->src_file, $file);

    return false;
  }

  /**
   * Add information of currently used image processor to debug output
   *
   * @return  void
   *
   * @since   4.0.0
   */
  public function info(): void
  {
    if($version = $this->version)
    {
      $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_USED_PROCESSOR', $version));

      return;
    }


      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_IM_NOTFOUND'));

      return;
  }

  /**
   * Read image from file or image string (stream)
   * Supported image-types: depending on IM version
   *
   * @param   string|resource  $file        Path to source file or image string or resource
   * @param   bool             $is_stream   True if $src is image string (stream) (default: false)
   * @param   bool             $base64      True if input string is base64 decoded (default: false)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   4.0.0
   */
  public function read($file, $is_stream = false, $base64 = false): bool
  {
    // Reset commands
    $this->commands     = [];
    $this->watermarking = false;

    $version = $this->discover();

    if($version === false)
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_IM_NOTFOUND'));

      return false;
    }

    // Prepare input string
    if(!$is_stream)
    {
      $file = Path::clean($file);

      if(!file_exists($file))
      {
        $file = JPATH_ROOT . \DIRECTORY_SEPARATOR . $file;

        $file = Path::clean($file);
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
      $this->commands['strip'] = ['-strip'];
    }

    $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_USED_PROCESSOR', $version));

    return true;
  }

  /**
   * Write image to file
   * Supported image-types: depending on IM version
   *
   * @param   string  $file     Path to destination file
   * @param   int     $quality  Quality of the resized image (1-100, default: 100)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   4.0.0
   */
  public function write($file, $quality = 100): bool
  {
    if(!$this->convertCommand)
    {
      return false;
    }

    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Define image type to write
    $path_parts = pathinfo($file);
    $type       = $path_parts['extension'];
    $type       = strtoupper($type);

    if($type)
    {
      $this->dst_type = $type;
    }
    else
    {
      $this->dst_type = $this->src_type;
    }

    // Create destination file path
    if(strpos($file, JPATH_ROOT) === false)
    {
      $file = JPATH_ROOT . '/' . $file;
    }
    $file = Path::clean($file);

    // Set output quality
    $this->commands['quality'] = ['-quality', (string) (int) $quality];

    // Rotate image, if needed (use auto-orient command)
    if($this->auto_orient)
    {
      $this->commands['auto-orient'] = ['-auto-orient'];

      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_AUTOORIENT_IMAGE'));
    }

    if($this->auto_orient && $this->method == 3)
    {
      $this->commands['repage'] = ['+repage'];
    }

    // Delete all metadata, if needed
    if(!$this->keep_metadata)
    {
      $this->commands['strip'] = ['-strip'];
    }

    $command        = $this->assemble($file);
    $this->src_file = str_replace('[0]', '', $this->src_file);

    if(!$this->renderImage($command, $file))
    {
      return false;
    }

    // If there is watermarking perform this last
    if($this->watermarking)
    {
      // Perform watermarking
      $wtm_files = $this->execWatermarking($file, $file);

      if($wtm_files === false || !is_file(Path::clean($wtm_files['dst_file'])))
      {
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARKING'));
        $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARKING'), 'error', 'jerror');

        return false;
      }

      // Overwrite src_file property
      $this->src_file = $wtm_files['dst_file'];
    }

    // Debugoutput: success
    $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_MANIPULATION_SUCCESSFUL'));

    // Delete watermarked temp file if existing
    if($this->watermarking && is_file(Path::clean($wtm_files['dst_file'])) && strpos($wtm_files['dst_file'], 'tmp_wtm_img') !== false)
    {
      File::delete($wtm_files['dst_file']);
    }

    // Delete resized watermark file
    if($this->watermarking && $wtm_files['wtm_file'] !== '' && is_file(Path::clean($wtm_files['wtm_file'])))
    {
      File::delete($wtm_files['wtm_file']);
    }

    // Clean up working area (frames and imginfo)
    $this->clearVariables();

    return true;
  }

  /**
   * Output the image as string (stream)
   * Supported image-types: ??
   *
   * @param   int     $quality  Quality of the resized image (1-100, default: 100)
   * @param   bool    $base64   String encoded with base64 (default: false)
   * @param   bool    $html     Return html string for direct output (default: false)
   * @param   string  $type     Set image type to write (default: same as source)
   *
   * @return  string  base64 encoded image string or html string
   *
   * @since   4.0.0
   */
  public function stream($quality = 100, $base64 = false, $html = false, $type = false): string
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Define image type to write
    if($type)
    {
      $this->dst_type = strtoupper($type);
    }
    else
    {
      $this->dst_type = $this->src_type;
    }

    // Temporary remove '[0]' from src_file
    $first_frame_only = false;

    if(\is_string($this->src_file) && strpos($this->src_file, '[0]') !== false)
    {
      $this->src_file   = str_replace('[0]', '', $this->src_file);
      $first_frame_only = true;
    }

    // Define temporary image file to be created
    $tmp_folder   = $this->app->get('tmp_path');
    $tmp_dst_file = $tmp_folder . '/tmp_dst_img_' . $this->rndNumber . '.' . strtolower($this->dst_type);

    // Create temporary source file from stream
    $tmp_src_file = $tmp_folder . '/tmp_src_img_' . $this->rndNumber . '.' . strtolower($this->src_type);

    if(\is_resource($this->src_file))
    {
      // We are dealing with a streamed resource
      rewind($this->src_file);
    }

    if(\is_string($this->src_file) && file_exists($this->src_file))
    {
      // We are dealing with a file path - copy it.
      File::copy($this->src_file, $tmp_src_file);
    }
    else
    {
      // We are dealing with a file content in a string - write it.
      file_put_contents($tmp_src_file, $this->src_file);
    }

    // Redefine scr_file variable
    $this->src_file = $tmp_src_file;

    // Select only first frame if to not keep animation
    if($first_frame_only)
    {
      // If resizing an animation but not preserving the animation, consider only first frame
      $this->onlyFirstFrame();
    }

    if(!$this->write($tmp_dst_file, $quality))
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_OUTPUT_IMAGE'));
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_OUTPUT_IMAGE'), 'error', 'jerror');
      $this->rollback($tmp_src_file, $tmp_dst_file);

      return false;
    }

    $stream = file_get_contents($tmp_dst_file);

    // Delete temporary image files
    if(file_exists($tmp_dst_file))
    {
      File::delete($tmp_dst_file);
    }

    if(file_exists($tmp_src_file))
    {
      File::delete($tmp_src_file);
    }

    if(!$base64)
    {
      // Output plain image stream
      return $stream;
    }

    // Base64 encoding
    $stream = base64_encode($stream);

    if($stream === false)
    {
      // Error
      return false;
    }

    // Completing the image string
    switch($this->dst_type)
    {
      case 'PNG':
        $stream = 'data:image/png;base64,' . $stream;
          break;

      case 'GIF':
        $stream = 'data:image/gif;base64,' . $stream;
          break;

      case 'JPEG':
      case 'JPG':
      default:
        $stream = 'data:image/jpeg;base64,' . $stream;
          break;
    }

    if($html)
    {
      return '<img src="' . $stream . '" />';
    }


      return $stream;


    return '';
  }

  /**
   * Resize image
   * Supported image-types: depending on IM version
   *
   * @param   int     $method         Resize to 0:noresize,1:height,2:width,3:proportional,4:crop
   * @param   int     $width          Width to resize
   * @param   int     $height         Height to resize
   * @param   int     $cropposition   Image section to be used for cropping (if settings=3)
   *                                  (0:upperleft,1:upperright,2:center,3:lowerleft,4:lowerright) default:2
   * @param   bool    $unsharp        true=sharpen the image during procession (default:false)
   *
   * @return  boolean True on success, false otherwise
   *
   * @since   4.0.0
   */
  public function resize($method, $width, $height, $cropposition = 2, $unsharp = false): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Prepare working area (imginfo)
    $this->src_imginfo = $this->res_imginfo;

    // store method
    $this->method = $method;

    // Get destination orientation
    $this->dst_imginfo['orientation'] = $this->src_imginfo['orientation'];

    // Conditions where no resize is needed
    $noResize = false;

    if($this->src_imginfo['orientation'] == $this->dst_imginfo['orientation'])
    {
      // dst and src same orientation
      if($method == 0 || ($this->src_imginfo['width'] <= $width && $this->src_imginfo['height'] <= $height))
      {
        $noResize = true;
      }
    }
    else
    {
      // dst and src different orientation
      if($method == 0 || ($this->src_imginfo['width'] <= $height && $this->src_imginfo['height'] <= $width))
      {
        $noResize = true;
      }
    }

    if($noResize)
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_RESIZE_NOT_NEEDED'));

      return true;
    }

    // Generate information about type, dimension and origin of resized image
    if(!($this->getResizeInfo($this->src_type, $method, $width, $height, $cropposition)))
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_ERROR_INVALID_IMAGEFILE'));
      $this->component->addLog(Text::_('COM_JOOMGALLERY_ERROR_INVALID_IMAGEFILE'), 'error', 'jerror');

      return false;
    }

    // Create debugoutput
    switch($method)
    {
      case 1:
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_RESIZE_TO_HEIGHT'));
          break;
      case 2:
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_RESIZE_TO_WIDTH'));
          break;
      case 3:
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_RESIZE_TO_MAX'));
          break;
      case 4:
        // Free resizing and cropping
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_RESIZE_TO_CROP'));
          break;
      default:
          break;
    }

    if($this->src_imginfo['animation'] && !$this->keep_anim)
    {
      // If resizing an animation but not preserving the animation, consider only first frame
      $this->onlyFirstFrame();
    }
    else
    {
      if($this->src_imginfo['animation'] && $this->keep_anim && $this->src_type == 'GIF')
      {
        // If resizing an animation, use coalesce for better results
        $this->commands['coalesce'] = ['-coalesce'];
      }
    }

    // Crop the source image before resiszing if offsets set before
    // example of crop: convert input -crop destwidthxdestheight+offsetx+offsety +repage output
    // +repage needed to delete the canvas
    if($method == 4)
    {
      // Assembling the imagick command for cropping
      $this->commands['crop'] = ['-crop', $this->dst_imginfo['src']['width'] . 'x' . $this->dst_imginfo['src']['height'] . '+' . $this->dst_imginfo['offset_x'] . '+' . $this->dst_imginfo['offset_y'], '+repage'];
    }

    if(!$noResize)
    {
      // Assembling the imagick command for resizing if resizing is needed
      $this->commands['resize'] = ['-resize', $this->dst_imginfo['width'] . 'x' . $this->dst_imginfo['height']];
    }

    if($unsharp)
    {
      // Assembling the imagick command for the unsharp masking
      $this->commands['unsharp'] = ['-unsharp', '3.5x1.2+1.0+0.10'];
    }

    // Clean up working area (imginfo)
    $this->res_imginfo                = $this->src_imginfo;
    $this->res_imginfo['width']       = $this->dst_imginfo['width'];
    $this->res_imginfo['height']      = $this->dst_imginfo['height'];
    $this->res_imginfo['orientation'] = $this->dst_imginfo['orientation'];

    return true;
  }

  /**
   * Rotate image
   * Supported image-types: depending on IM version
   *
   * @param   int     $angle          Angle to rotate the image anticlockwise
   * @param   bool    $auto_orient    Auto orient image based on exif orientation (jpg only)
   *
   * @return  bool    True on success, false otherwise (false, if no rotation is needed)
   *
   * @since   3.4.0
   */
  public function rotate($angle, $auto_orient = false): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Prepare working area (imginfo)
    $this->src_imginfo = $this->res_imginfo;

    if($angle == 0 && !$auto_orient)
    {
      // Nothing to do
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ROTATE_NOT_NEEDED'));

      return true;
    }

    // Definition of type, dimension and origin of rotated image
    $this->dst_imginfo['width']       = $this->dst_imginfo['src']['width'] = $this->src_imginfo['width'];
    $this->dst_imginfo['height']      = $this->dst_imginfo['src']['height'] = $this->src_imginfo['height'];
    $this->dst_imginfo['orientation'] = $this->src_imginfo['orientation'];
    $this->dst_imginfo['offset_x']    = 0;
    $this->dst_imginfo['offset_y']    = 0;

    // Get rotation angle
    if($auto_orient && isset($this->src_imginfo['exif']['IFD0']['Orientation']))
    {
      $this->auto_orient = true;

      return true;
    }


      if($angle == 0 && $this->dst_imginfo['flip'] == 'none')
      {
        // Nothing to do
        $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ROTATE_NOT_NEEDED'));

        return true;
      }

      $this->dst_imginfo['angle'] = $angle;
      $this->dst_imginfo['flip']  = 'none';


    if($this->src_imginfo['animation'] && !$this->keep_anim)
    {
      // If resizing an animation but not preserving the animation, consider only first frame
      $this->onlyFirstFrame();
    }
    else
    {
      if($this->src_imginfo['animation'] && $this->keep_anim && $this->src_type == 'GIF')
      {
        // If resizing an animation, use coalesce for better results
        $this->commands['coalesce'] = ['-coalesce'];
      }
    }

    if(!$this->auto_orient && $this->dst_imginfo['angle'] > 0)
    {
      $this->commands['rotate'] = ['-rotate', '-' . $angle];
      $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_ROTATE_BY_ANGLE', $angle));
    }

    // Clean up working area (imginfo)
    $this->res_imginfo                = $this->src_imginfo;
    $this->res_imginfo['width']       = $this->dst_imginfo['width'];
    $this->res_imginfo['height']      = $this->dst_imginfo['height'];
    $this->res_imginfo['orientation'] = $this->dst_imginfo['orientation'];

    return true;
  }

  /**
   * Flip image
   * Supported image-types: depending on IM version
   *
   * @param   int     $direction       Direction to flip the image (0:none,1:horizontal,2:vertical,3:both)
   *
   * @return  bool    True on success, false otherwise (false, if no flipping is needed)
   *
   * @since   4.0.0
   */
  public function flip($direction): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Prepare working area (imginfo)
    $this->src_imginfo = $this->res_imginfo;

    if($direction == 0)
    {
      // Nothing to do
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_FLIP_NOT_NEEDED'));

      return true;
    }

    // Get info for destination frames
    switch($direction)
    {
      case 1:
        $this->dst_imginfo['flip'] = 'horizontally';
          break;

      case 2:
        $this->dst_imginfo['flip'] = 'vertically';
          break;

      case 3:
        $this->dst_imginfo['flip'] = 'both';
          break;

      default:
        $this->dst_imginfo['flip'] = 'none';
          break;
    }
    $this->dst_imginfo['width']       = $this->dst_imginfo['src']['width'] = $this->src_imginfo['width'];
    $this->dst_imginfo['height']      = $this->dst_imginfo['src']['height'] = $this->src_imginfo['height'];
    $this->dst_imginfo['orientation'] = $this->src_imginfo['orientation'];
    $this->dst_imginfo['offset_x']    = 0;
    $this->dst_imginfo['offset_y']    = 0;
    $this->dst_imginfo['angle']       = 0;
    $this->dst_imginfo['quality']     = 100;

    if($this->src_imginfo['animation'] && !$this->keep_anim)
    {
      // If resizing an animation but not preserving the animation, consider only first frame
      $this->onlyFirstFrame();
    }
    else
    {
      if($this->src_imginfo['animation'] && $this->keep_anim && $this->src_type == 'GIF')
      {
        // If resizing an animation, use coalesce for better results
        $this->commands['coalesce'] = ['-coalesce'];
      }
    }

    // Capture commands
    $this->commands['flip'] = [];

    if($this->dst_imginfo['flip'] == 'vertically' || $this->dst_imginfo['flip'] == 'both')
    {
      $this->commands['flip'][] = '-flip';
    }

    if($this->dst_imginfo['flip'] == 'horizontally' || $this->dst_imginfo['flip'] == 'both')
    {
      $this->commands['flip'][] = '-flop';
    }

    // Add debugoutput
    $this->component->addDebug(Text::sprintf('COM_JOOMGALLERY_SERVICE_FLIP_BY', $this->dst_imginfo['flip']));

    // Clean up working area (imginfo)
    $this->res_imginfo                = $this->src_imginfo;
    $this->res_imginfo['width']       = $this->dst_imginfo['width'];
    $this->res_imginfo['height']      = $this->dst_imginfo['height'];
    $this->res_imginfo['orientation'] = $this->dst_imginfo['orientation'];

    return true;
  }

  /**
   * Auto orientation of the image based on EXIF meta data
   * Supported image-types: depending on IM version
   *
   * @return  bool    True on success, false otherwise (true, if no orientation is needed)
   *
   * @since   4.0.0
   */
  public function orient(): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    $this->auto_orient = true;

    if(isset($this->metadata['exif']['IFD0']['Orientation']))
    {
      $this->autoOrient($this->metadata['exif']['IFD0']['Orientation']);
    }

    return true;
  }

  /**
   * Add watermark to an image
   * Supported image-types: depending on IM version
   *
   * @param   string  $wtm_file       Path to watermark file
   * @param   int     $wtm_pos        Positioning of the watermark
   *                                  (1:topleft,2:topcenter,3:topright,4:middleleft,5:middlecenter
   *                                   6:middleright,7:bottomleft,8:bottomcenter,9:bottomright)
   * @param   int     $wtm_resize     resize watermark (0:noresize,1:height,2:width,3:proportional)
   * @param   int     $wtm_newSize    new size of the resized watermark in percent related to the file (1-100)
   * @param   int     $opacity        opacity of the watermark on the image in percent (0-100 / 0:invisible,100:fullcoverage)
   *
   * @return  bool    True on success, false otherwise
   *
   * @since   3.5.1
   */
  public function watermark($wtm_file, $wtm_pos, $wtm_resize, $wtm_newSize, $opacity): bool
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Ensure that the watermark path is valid and clean
    $wtm_file = Path::clean($wtm_file);

    if(!file_exists($wtm_file))
    {
      $wtm_file = JPATH_ROOT . \DIRECTORY_SEPARATOR . $wtm_file;

      $wtm_file = Path::clean($wtm_file);
    }

    // Checks if watermark file is existent
    if(!is_file(Path::clean($wtm_file)))
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARK_NOT_EXIST'));
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_ERROR_WATERMARK_NOT_EXIST'), 'error', 'jerror');

      return false;
    }

    // Analysis and validation of the source watermark-image
    $tmp_res_imginfo = $this->res_imginfo;
    $tmp_src_type    = $this->src_type;

    if(!($this->src_imginfo = $this->analyse($wtm_file)))
    {
      $this->component->addDebug(Text::_('COM_JOOMGALLERY_ERROR_INVALID_WTMFILE'));
      $this->component->addLog(Text::_('COM_JOOMGALLERY_ERROR_INVALID_WTMFILE'), 'error', 'jerror');

      return false;
    }

    // Restore important info
    $this->res_imginfo = $tmp_res_imginfo;
    $this->wtm_type    = $this->src_type;
    $this->src_type    = $tmp_src_type;
    $this->dst_type    = $tmp_src_type;

    // Create debugoutput
    $this->component->addDebug(Text::_('COM_JOOMGALLERY_SERVICE_WATERMARKING'));

    // Set watermark hint
    $this->watermarking = true;

    // Set watermarking settings
    $this->wtm_imginfo = ['wtm_pos' => $wtm_pos, 'wtm_resize' => $wtm_resize, 'wtm_newSize' => $wtm_newSize, 'imginfo' => $this->src_imginfo];

    if($this->res_imginfo['animation'] && !$this->keep_anim)
    {
      $this->onlyFirstFrame();
    }

    $this->commands['watermark'] = [$wtm_file, (string) $opacity];

    return true;
  }

  /**
   * Get supported image types
   *
   * @return  array   list of supported image types (uppercase)
   *
   * @since   4.0.0
   */
  public function getTypes(): array
  {
    if($this->discover() === false
      || $this->runProcess([$this->convertCommand[0], '-list', 'format'], $stdout, 10) !== 0
      || $stdout === '')
    {
      return [];
    }

    $output = preg_split('/\r\n|\n|\r/', rtrim($stdout));

    // skip first two lines of output
    array_splice($output, 0, 2);

    // skip last four lines of output
    array_splice($output, -4);

    $types = [];

    foreach($output as $key => $line)
    {
      // skip empty line
      if($line === '')
      {
        continue;
      }

      $pos = strpos($line, '           ');

      // skip lines starting with huge space
      if(strpos($line, '           ') === 0)
      {
        continue;
      }

      // replace spaces with ';'
      $line = preg_replace('!\s+!', ';', $line);

      // split string by separator ';'
      $temp_arr = explode(';', $line, 3);

      // remove '*' from type
      $type = str_replace('*', '', $temp_arr[1]);

      // add second value of array to types
      array_push($types, $type);
    }

    return $types;
  }

  //////////////////////////////////////////////////
  //   Protected functions with basic features.
  //////////////////////////////////////////////////

  /**
   * Assemble the convert command
   * Supported image-types: depending on IM version
   *
   * @param   string   $file     Path to the destination file
   *
   * @return  array   Convert command
   *
   * @since   4.0.0
   */
  protected function assemble($file): array
  {
    $command = $this->convertCommand;

    foreach(['coalesce', 'auto-orient', 'repage', 'strip', 'rotate', 'flip', 'crop', 'resize', 'quality', 'unsharp'] as $option)
    {
      array_push($command, ...($this->commands[$option] ?? []));
    }

    $command[] = $this->src_file;
    $command[] = $file;

    return $command;
  }

  /**
   * Watermarking an image and store it to the given path.
   * -- A temporary watermarked image will be created if no path is given.
   * -- The global source file is used if no source if given
   * Supported image-types: depending on IM version
   *
   * @param   string   $src_file   File to be watermarked (default: $this->src_file)
   * @param   string   $dst_file   Path where the watermarked file is stored (default: temp-file creation)
   *
   * @return  mixed   Paths to the created files on success, false otherwise
   *
   * @since   4.0.0
   */
  protected function execWatermarking($src_file = false, $dst_file = false)
  {
    // Check image availability
    if(empty($this->res_imginfo['width']) || empty($this->res_imginfo['height']))
    {
      $this->component->addLog(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'), 'error', 'jerror');
      throw new \Exception(Text::_('COM_JOOMGALLERY_SERVICE_WORKSPACE_MISSING'));
    }

    // Prepare working area (imginfo)
    $this->src_imginfo = $this->wtm_imginfo['imginfo'];

    // Generate information about type, dimension and origin of watermark
    $position = $this->getWatermarkingInfo($this->res_imginfo, $this->wtm_imginfo['wtm_pos'], $this->wtm_imginfo['wtm_resize'], $this->wtm_imginfo['wtm_newSize']);

    [$watermark, $opacity] = $this->commands['watermark'];
    $size                  = $this->dst_imginfo['width'] . 'x' . $this->dst_imginfo['height'];
    $offset                = '+' . $position[0] . '+' . $position[1];
    $src_file              = Path::clean($src_file ?: $this->src_file);
    $tmp_folder            = $this->app->get('tmp_path');
    $dst_file              = Path::clean($dst_file ?: $tmp_folder . '/tmp_wtm_img_' . $this->rndNumber . '.' . strtolower($this->src_type));
    $wtm_file              = '';

    if($this->res_imginfo['animation'] && $this->keep_anim && $this->dst_type === 'GIF')
    {
      $wtm_file = $tmp_folder . '/tmp_wtm_' . $this->rndNumber . '.' . strtolower($this->wtm_type);
      $resize   = [...$this->convertCommand, '-resize', $size, $watermark, $wtm_file];

      if(!$this->renderImage($resize, $wtm_file))
      {
        return false;
      }

      $command = [
        ...$this->convertCommand, $src_file, '-coalesce', '-gravity', 'northwest', '-geometry', $offset,
        'null:', $wtm_file, '-layers', 'composite', '-layers', 'optimize', $dst_file];
    }
    else
    {
      if($this->res_imginfo['animation'] && !$this->keep_anim)
      {
        $src_file = str_ends_with($src_file, '[0]') ? $src_file : $src_file . '[0]';
      }

      $command = [
        ...$this->convertCommand, $watermark, '-resize', $size, $src_file, '+swap', '-gravity', 'northwest',
        '-geometry', $offset, '-define', 'compose:args=' . $opacity . ',100', '-compose', 'dissolve', '-composite', $dst_file];
    }

    if(!$this->renderImage($command, $dst_file))
    {
      if($wtm_file !== '' && is_file($wtm_file))
      {
        File::delete($wtm_file);
      }

      return false;
    }

    return ['dst_file' => $dst_file, 'wtm_file' => $wtm_file];
  }

  /**
   * Add [0] to src_file path in order to process only
   * the first image frame
   *
   * @since   4.0.0
   */
  protected function onlyFirstFrame(): void
  {
    if(strpos($this->src_file, '[0]') === false)
    {
      $this->src_file = $this->src_file . '[0]';
    }
  }
}
