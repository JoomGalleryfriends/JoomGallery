<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Site\View\Gallery;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\View\JoomGalleryView;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;

/**
 * View class for a gallery view of Joomgallery.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class HtmlView extends JoomGalleryView
{
  /**
   * The media object
   *
   * @var  \stdClass
   */
  protected $item;

  /**
   * The page parameters
   *
   * @var    array
   *
   * @since  4.0.0
   */
  protected $params = [];

  /**
   * Display the view
   *
   * @param   string  $tpl  Template name
   *
   * @return void
   *
   * @throws \Exception
   */
  public function display($tpl = null)
  {
    // The list can contain images unlocked only for the current visitor.
    $this->app->setHeader('Cache-Control', 'private, no-store', true);

    /** @var GalleryModel $model */
    $model = $this->getModel();

    $this->state  = $model->getState();
    $this->params = $model->getParams();
    $this->item   = $model->getItem();
    $this->itemid = $this->app->getMenu()->getActive()->id;

    // Load images
    $this->item->images             = new \stdClass();
    $this->item->images->items      = $model->getImages();
    $this->item->images->pagination = $model->getImagesPagination();

    // Load images serach filters
    $this->filterForm    = $model->getFilterForm();
    $this->activeFilters = $model->getActiveFilters();

    // We do not need to filter by language when multilingual is disabled
    if(!Multilanguage::isEnabled())
    {
      unset($this->activeFilters['language']);
      $this->filterForm->removeField('language', 'filter');
    }

    // Check for errors.
    if(\count($errors = $model->getErrors()))
    {
      throw new GenericDataException(implode("\n", $errors), 500);
    }

    // Prepares the document breadcrumbs
    $this->_prepareDocument();

    parent::display($tpl);
  }

  /**
   * Prepares the document
   *
   * @return void
   *
   * @throws \Exception
   */
  protected function _prepareDocument()
  {
    $menus = $this->app->getMenu();
    $title = null;

    // Because the application sets a default page title,
    // We need to get it from the menu item itself
    $menu = $menus->getActive();

    if($menu)
    {
      $this->params['menu']->def('page_heading', $this->params['menu']->get('page_title', $menu->title));
    }
    else
    {
      $this->params['menu']->def('page_heading', Text::_('JoomGallery'));
    }

    $title = $this->params['menu']->get('page_title', '');

    if(empty($title))
    {
      $title = $this->app->get('sitename');
    }
    elseif($this->app->get('sitename_pagetitles', 0) == 1)
    {
      $title = Text::sprintf('JPAGETITLE', $this->app->get('sitename'), $title);
    }
    elseif($this->app->get('sitename_pagetitles', 0) == 2)
    {
      $title = Text::sprintf('JPAGETITLE', $title, $this->app->get('sitename'));
    }

    $this->document->setTitle($title);

    if($this->params['menu']->get('menu-meta_description'))
    {
      $this->document->setDescription($this->params['menu']->get('menu-meta_description'));
    }

    if($this->params['menu']->get('menu-meta_keywords'))
    {
      $this->document->setMetadata('keywords', $this->params['menu']->get('menu-meta_keywords'));
    }

    if($this->params['menu']->get('robots'))
    {
      $this->document->setMetadata('robots', $this->params['menu']->get('robots'));
    }
  }
}
