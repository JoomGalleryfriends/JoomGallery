<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

\defined('_JEXEC') || die;

use Joomgallery\Plugin\Finder\Joomgallery\Extension\JoomImage;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;
use Joomla\Database\DatabaseInterface;

/**
 * Clean up search links created before category passwords were enforced.
 *
 * @since  4.5.0
 */
return new class implements InstallerScriptInterface
{
  public function install(InstallerAdapter $adapter): bool
  {
    return true;
  }

  public function update(InstallerAdapter $adapter): bool
  {
    return true;
  }

  public function uninstall(InstallerAdapter $adapter): bool
  {
    return true;
  }

  public function preflight(string $type, InstallerAdapter $adapter): bool
  {
    return true;
  }

  /**
   * Purge protected JoomGallery links after the Finder plugin is installed or updated.
   *
   * @param   string            $type     Installation action.
   * @param   InstallerAdapter  $adapter  Joomla plugin installer adapter.
   *
   * @return  bool  True on success.
   *
   * @since   4.5.0
   */
  public function postflight(string $type, InstallerAdapter $adapter): bool
  {
    if(!\in_array($type, ['install', 'update'], true))
    {
      return true;
    }

    $db = Factory::getContainer()->get(DatabaseInterface::class);
    $tables = $db->getTableList();

    if( !\in_array($db->replacePrefix('#__finder_links'), $tables, true) ||
        !\in_array($db->replacePrefix('#__joomgallery'), $tables, true) ||
        !\in_array($db->replacePrefix('#__joomgallery_categories'), $tables, true)
      )
    {
      return true;
    }

    require_once __DIR__ . '/src/Extension/JoomImage.php';

    JoomImage::purgeRestrictedLinks($db, new Indexer($db));

    return true;
  }
};
