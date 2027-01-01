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

use Joomgallery\Component\Joomgallery\Administrator\Model\ImagesModel as AdminImagesModel;
use Joomla\Database\QueryInterface;

/**
 * Model to get a list of image records.
 *
 * @package JoomGallery
 * @since   4.0.0
 */
class ImagesModel extends AdminImagesModel
{
  /**
   * Constructor
   *
   * @param   array  $config  An optional associative array of configuration settings.
   *
   * @return  void
   * @since   4.0.0
   */
  function __construct($config = [])
  {
    if(!empty($config['context']))
    {
      $this->context = (string) $config['context'];
    }

    if(empty($config['filter_fields']))
    {
      $config['filter_fields'] = [
        'ordering', 'a.ordering',
        'hits', 'a.hits',
        'downloads', 'a.downloads',
        'votes', 'a.votes',
        'votesum', 'a.votesum',
        'approved', 'a.approved',
        'title', 'a.title',
        'alias', 'a.alias',
        'catid', 'a.catid',
        'published', 'a.published',
        'author', 'a.author',
        'language', 'a.language',
        'description', 'a.description',
        'access', 'a.access',
        'hidden', 'a.hidden',
        'featured', 'a.featured',
        'created_time', 'a.created_time',
        'created_by', 'a.created_by',
        'modified_time', 'a.modified_time',
        'modified_by', 'a.modified_by',
        'id', 'a.id',
        'date', 'a.date',
      ];
    }

    parent::__construct($config);
  }

  /**
   * Method to auto-populate the model state.
   *
   * Note. Calling getState in this method will result in recursion.
   *
   * @param   string  $ordering   Elements order
   * @param   string  $direction  Order direction
   *
   * @return  void
   *
   * @throws  \Exception
   *
   * @since   4.0.0
   */
  protected function populateState($ordering = 'a.ordering', $direction = 'ASC')
  {
    // List state information.
    parent::populateState($ordering, $direction);

    // Set filters based on how the view is used.
    // e.g. user list of images: $this->setState('filter.created_by', Factory::getApplication()->getIdentity());

    $this->loadComponentParams();
  }

  /**
   * Build an SQL query to load the list data.
   *
   * @return  DatabaseQuery
   *
   * @since   4.0.0
   */
  protected function getListQuery()
  {
    $query = parent::getListQuery();
    $this->applyGalleryCategoryVisibility($query);

    return $query;
  }

  /**
   * Apply the gallery visibility rule to the unpaginated count query as well.
   *
   * @return  QueryInterface  Query returning the visible image IDs.
   *
   * @since   4.5.0
   */
  protected function getCountListQuery()
  {
    $query = parent::getCountListQuery();
    $this->applyGalleryCategoryVisibility($query);

    return $query;
  }

  /**
   * Include the session's category unlocks in gallery list and count cache keys.
   *
   * @param   string  $id  Additional identifier for the cached result.
   *
   * @return  string  List model cache identifier.
   *
   * @since   4.5.0
   */
  protected function getStoreId($id = '')
  {
    return parent::getStoreId($id . ':' . serialize($this->getState('filter.gallery.unlockedCategories')));
  }

  /**
   * Exclude images in unavailable categories or under any restricted ancestor.
   *
   * @param   QueryInterface  $query  Image query with the category table already joined.
   *
   * @return  void
   *
   * @since   4.5.0
   */
  private function applyGalleryCategoryVisibility(QueryInterface $query): void
  {
    $unlocked = $this->getState('filter.gallery.unlockedCategories');

    // Other image lists, such as the user's management list, have their own policy.
    if(!\is_array($unlocked))
    {
      return;
    }

    $viewLevels = array_map('intval', (array) $this->getState('filter.access'));

    if(!$viewLevels)
    {
      $query->where('1 = 0');

      return;
    }

    $db       = $this->getDatabase();
    $qn       = $db->quoteName(...);
    $locked   = $qn('ancestor.password') . ' <> ' . $db->quote('');
    $unlocked = array_map('intval', $unlocked);

    if($unlocked)
    {
      $locked .= ' AND ' . $qn('ancestor.id') . ' NOT IN (' . implode(',', $unlocked) . ')';
    }

    // Test the category and its ancestors in one correlated query, before pagination.
    $restricted = $db->createQuery()
      ->select('1')
      ->from($qn(_JOOM_TABLE_CATEGORIES, 'ancestor'))
      ->where($qn('ancestor.lft') . ' <= ' . $qn('category.lft'))
      ->where($qn('ancestor.rgt') . ' >= ' . $qn('category.rgt'))
      ->where('(' . $qn('ancestor.level') . ' > 0 OR ' . $qn('ancestor.id') . ' = ' . $qn('category.id') . ')')
    ->where(
        '(' . $qn('ancestor.published') . ' <> 1 OR ' . $qn('ancestor.access') . ' NOT IN ('
        . implode(',', $viewLevels) . ') OR (' . $locked . '))'
    );

    $query->where($qn('category.id') . ' IS NOT NULL')
      ->where($qn('category.lft') . ' >= 0')
      ->where($qn('category.rgt') . ' > ' . $qn('category.lft'))
      ->where('NOT EXISTS (' . $restricted . ')');
  }

  /**
   * Method to get an array of data items
   *
   * @return  mixed An array of data on success, false on failure.
   */
  public function getItems()
  {
    $items = parent::getItems();
    $start = $this->getState('list.start');

    if($start > 0)
    {
      $pages = \boolval($this->getState('list.pages', 1));

      if(!$pages)
      {
        // Make sure $start=1 starts at the first image
        $items = \array_slice($items, $start - 1);
      }
    }

    return $items;
  }

  /**
   * Method to get the starting number of items for the data set.
   *
   * @return  integer  The starting number of items available in the data set.
   *
   * @since   4.2.0
   */
  public function getStart()
  {
    $store = $this->getStoreId('getstart');

    // Try to load the data from internal storage.
    if(isset($this->cache[$store]))
    {
      return $this->cache[$store];
    }

    $start = $this->getState('list.start');

    if($start > 0)
    {
      if($this->globalLimit && $start >= $this->globalLimit)
      {
        return 0;
      }

      $pages = \boolval($this->getState('list.pages', 1));
      $limit = $this->getState('list.limit');
      $total = $this->getTotal();

      if($pages && ($start > $total - $limit))
      {
        // Get a start value that makes sense for pagination
        $start = max(0, (int) (ceil($total / $limit) - 1) * $limit);
      }
    }

    // Add the total to the internal cache.
    $this->cache[$store] = $start;

    return $this->cache[$store];
  }

  /**
   * Method to clear filter state.
   *
   * @since   4.4.0
   */
  public function clearFilter()
  {
    $defaults = [
      'search'         => '',
      'published'      => '*',
      'language'       => '',
      'showunapproved' => '1',
      'showhidden'     => '1',
      'access'         => [],
      'created_by'     => '',
      'category'       => [],
      'tag'            => [],
      'and'            => false,
    ];

    // Guess context
    $com     = $this->app->getInput()->get('option', 'com_joomgallery', 'string');
    $view    = $this->app->getInput()->get('view', '', 'string');
    $context = $com . '.' . $view . '.images';

    if($view == 'images')
    {
      $context = $com . '.images';
    }

    foreach($defaults as $name => $default)
    {
      $this->app->setUserState($context . '.filter.' . $name, null);
      $this->setState('filter.' . $name, $default);
    }
  }
}
