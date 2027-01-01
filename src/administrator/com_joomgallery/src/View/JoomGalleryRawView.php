<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\View;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;

abstract class JoomGalleryRawView extends JoomGalleryView
{
  /**
   * Check whether a variant resolves to the same adapter path as the original.
   *
   * @param   object  $image  Stored image record.
   * @param   string  $path   Resolved variant path on the image's adapter.
   *
   * @return  bool  True if the path resolves to the original image.
   *
   * @since   4.5.0
   */
  protected function isOriginalImagePath(object $image, string $path): bool
  {
    $original = JoomHelper::getImg($image, 'original', false, false);

    if(!\is_string($original) || $original === '')
    {
      throw new \RuntimeException('Unable to resolve the original image path');
    }

    $original = trim(str_replace('\\', '/', $original), '/');
    $path     = trim(str_replace('\\', '/', $path), '/');

    return PHP_OS_FAMILY === 'Windows' ? strcasecmp($path, $original) === 0 : $path === $original;
  }

  /**
   * Send a binary resource to the client.
   *
   * @param   resource  $resource
   * @param   string    $mimeType
   * @param   string    $filename
   * @param   int       $size
   *
   * @return  void
   */
  protected function outputResource($resource, string $mimeType, string $filename, int $size): void
  {
    // Set mime encoding to document
    $this->getDocument()->setMimeEncoding($mimeType);

    // Set header to specify the file name
    $this->app->setHeader('Content-Type', $mimeType, true);
    $this->app->setHeader('Content-Disposition', 'inline; filename="' . addcslashes(basename($filename), '"\\') . '"', true);
    $this->app->setHeader('Content-Length', (string) $size, true);
    $this->app->setHeader('Cache-Control', 'no-cache, must-revalidate', true);
    $this->app->setHeader('Pragma', 'no-cache', true);

    // Required for large files to work properly
    if(ob_get_level() > 0) ob_end_clean();

    $this->app->sendHeaders();

    fpassthru($resource);
    fclose($resource);

    $this->app->close();
  }

  /**
   * Send a ASCII only string response to the client.
   *
   * @param   string   $content  The ASCII string
   *
   * @return  void
   */
  protected function outputText(string $content): void
  {
    $this->getDocument()->setMimeEncoding('text/plain');

    $this->app->setHeader('Content-Type', 'text/plain; charset=US-ASCII', true);
    $this->app->setHeader('Content-Length', (string) \strlen($content), true);
    $this->app->setHeader('Cache-Control', 'no-cache, must-revalidate', true);
    $this->app->setHeader('Pragma', 'no-cache', true);

    // Required for large files to work properly
    if(ob_get_level() > 0) ob_end_clean();

    $this->app->sendHeaders();

    echo $content;

    $this->app->close();
  }

  /**
   * Send an error response for a raw request.
   *
   * @param   int      $status
   * @param   string   $message
   *
   * @return  void
   */
  protected function outputError(int $status, string $message): void
  {
    $this->app->setHeader('Status', (string) $status, true);
    $this->app->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
    $this->app->setHeader('Cache-Control', 'no-store', true);
    $this->app->setHeader('Content-Length', (string) \strlen($message), true);

    // Required for large files to work properly
    if(ob_get_level() > 0) ob_end_clean();

    echo $message;

    $this->app->close();
  }
}
