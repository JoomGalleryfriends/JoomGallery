<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Site\View\Category;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomgallery\Component\Joomgallery\Administrator\View\Category\RawView as AdminRawView;
use Joomgallery\Component\Joomgallery\Site\Model\CategoryModel;
use Joomla\CMS\Language\Text;

/**
 * Serve the frontend category thumbnail.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class RawView extends AdminRawView
{
  /**
   * Display the authorized category thumbnail or the fallback image.
   *
   * @param   string  $tpl  Template name.
   *
   * @return  void
   */
  public function display($tpl = null)
  {
    $input = $this->app->getInput();
    $id    = $input->getInt('id', 0);
    $type  = $input->getString('type', 'thumbnail');

    if($id < 1 || !\in_array($type, ['thumbnail', 'thumb'], true))
    {
      $this->outputError(404, Text::_('COM_JOOMGALLERY_ERROR_UNAVAILABLE_VIEW'));

      return;
    }

    /** @var CategoryModel $model */
    $model = $this->getModel();

    try
    {
      $model->getState();
      $category    = $model->getItem($id);
      $restriction = $model->getReadRestriction();
    }
    catch (\Exception $e)
    {
      $restriction = 'COM_JOOMGALLERY_ERROR_UNAVAILABLE_VIEW';
    }

    if($restriction !== null)
    {
      $status = $restriction === 'COM_JOOMGALLERY_ERROR_UNAVAILABLE_VIEW' ? 404 : 403;
      $this->outputError($status, Text::_($restriction));

      return;
    }

    $allowRandom = (bool) $this->component->getConfig()->get('jg_category_view_subcategories_random_image', 1);
    $image       = $model->getThumbnailImage($category, $allowRandom);

    // Pass the authorized image and fixed derivative to the shared streamer.
    $message = Text::_('COM_JOOMGALLERY_ERROR_UNAVAILABLE_VIEW');

    try
    {
      $path = JoomHelper::getImg($image ?? 0, 'thumbnail', false, false);

      // A configured thumbnail path may never turn this endpoint into an original delivery route.
      if(!\is_string($path) || $path === '' || ($image && $this->isOriginalImagePath($image, $path)))
      {
        $this->outputError(404, $message);

        return;
      }
    }
    catch (\Exception $e)
    {
      $this->outputError(404, $message);

      return;
    }

    $this->streamCategoryImage($path, $image ? $image->filesystem : 'local-images', $message);
  }
}
