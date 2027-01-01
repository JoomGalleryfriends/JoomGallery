<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\View\Category;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomgallery\Component\Joomgallery\Administrator\View\JoomGalleryRawView;
use Joomla\Component\Media\Administrator\Exception\FileNotFoundException;
use Joomla\Component\Media\Administrator\Exception\InvalidPathException;

/**
 * Raw view class for a single Image.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class RawView extends JoomGalleryRawView
{
  /**
   * Raw view display method, outputs one image
   *
   * @param   string  $tpl  Template name
   *
   * @return void
   *
   * @throws \Exception
   */
  public function display($tpl = null)
  {
    // Get request variables
    $type = $this->app->input->get('type', 'thumbnail', 'word');
    $id   = $this->app->input->get('id', 0, 'int');

    // Get image path
    $img_path = JoomHelper::getCatImg($id, $type, false, false);

    $this->streamCategoryImage($img_path, $id === 0 ? 'local-images' : '');
  }

  /**
   * Stream a resolved category image through the selected adapter.
   *
   * @param   string       $path          Resolved image path.
   * @param   string       $adapter       Filesystem adapter, or empty for the configured default.
   * @param   string|null  $errorMessage  Optional public message for a failed read.
   *
   * @return  void
   *
   * @since   4.5.0
   */
  protected function streamCategoryImage(string $path, string $adapter, ?string $errorMessage = null): void
  {
    $this->component->createFilesystem($adapter);

    try
    {
      [$fileInfo, $resource] = $this->component->getFilesystem()->getResource($path);
    }
    catch (FileNotFoundException | InvalidPathException $e)
    {
      $this->outputError(404, $errorMessage ?? $e->getMessage());

      return;
    }

    $this->outputResource($resource, $fileInfo->mime_type, $path, $fileInfo->size);
  }
}
