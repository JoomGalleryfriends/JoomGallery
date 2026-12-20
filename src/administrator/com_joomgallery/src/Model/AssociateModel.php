<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

namespace Joomgallery\Component\Joomgallery\Administrator\Model;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Model\JoomAdminModel;
use Joomla\CMS\Language\Associations;
use Joomla\CMS\Language\LanguageHelper;

/**
 * Model for creating associated image variants.
 *
 * @package JoomGallery
 * @since   4.6.0
 */
class AssociateModel extends JoomAdminModel
{
  /**
   * Number of image groups per page.
   *
   * @var  integer
   */
  protected $limit = 10;

  /**
   * Cached list of all incomplete image groups.
   *
   * @var  array|null
   */
  protected $allItems = null;

  /**
   * Get image groups for the current page.
   *
   * @return  array
   */
  public function getItems()
  {
    $items = $this->getAllItems();

    $input      = $this->app->getInput();
    $limitstart = max(0, $input->getInt('limitstart', 0));

    return \array_slice($items, $limitstart, $this->limit);
  }

  /**
   * Get the total number of incomplete image groups.
   *
   * @return  integer
   */
  public function getTotal()
  {
    return \count($this->getAllItems());
  }

  /**
   * Get all image groups with missing language variants.
   *
   * @return  array
   */
  protected function getAllItems()
  {
    if($this->allItems !== null)
    {
      return $this->allItems;
    }

    $this->allItems = [];

    if(!Associations::isEnabled())
    {
      return $this->allItems;
    }

    $languages = LanguageHelper::getContentLanguages(false, false, null, 'ordering', 'asc');

    if(empty($languages))
    {
      return $this->allItems;
    }

    $db = $this->getDatabase();

    $query = $db->getQuery(true)
    ->select(
        [
          $db->quoteName('id'),
          $db->quoteName('title'),
          $db->quoteName('alias'),
          $db->quoteName('description'),
          $db->quoteName('language'),
          $db->quoteName('catid'),
          $db->quoteName('image_ref'),
        ]
    )
      ->from($db->quoteName('#__joomgallery'))
      ->where($db->quoteName('language') . ' <> :allLanguage')
      ->order($db->quoteName('id') . ' ASC');

    $allLanguage = '*';

    $query->bind(':allLanguage', $allLanguage);

    $db->setQuery($query);

    $images = $db->loadObjectList();

    if(empty($images))
    {
      return $this->allItems;
    }

    // Group images by their shared physical image reference.
    $groups = [];

    foreach($images as $image)
    {
      if(!empty($image->image_ref))
      {
        $groupKey = 'ref-' . (int) $image->image_ref;
      }
      else
      {
        $groupKey = 'image-' . (int) $image->id;
      }

      $groups[$groupKey][] = $image;
    }

    foreach($groups as $group)
    {
      // The lowest image ID is used as the basis.
      $item = $group[0];

      // Store the first (lowest-ID) image for each language.
      $item->translations = [];

      foreach($group as $image)
      {
        if(!isset($item->translations[$image->language]))
        {
          $item->translations[$image->language] = $image;
        }
      }

      // Find languages that are still missing.
      $missingLanguages = [];

      foreach($languages as $language)
      {
        if($language->lang_code === $item->language)
        {
          continue;
        }

        if(!isset($item->translations[$language->lang_code]))
        {
          $missingLanguages[] = $language;
        }
      }

      if(empty($missingLanguages))
      {
        continue;
      }

      $item->missingLanguages = $missingLanguages;

      $this->allItems[] = $item;
    }

    return $this->allItems;
  }
}
