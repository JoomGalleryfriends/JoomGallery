<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 *
 * Position counter and mini gallery of the image view.
 * Based on the plugin plg_joomgallery_navigationprevnext by vodkomotornik (GPL v3 or later).
 *
 * $displayData['navigation']   Result of ImageModel::getNavigation()
 * $displayData['returnToken']  Encoded return url (as used for the previous/next buttons)
 * $displayData['options']      position (bool), thumbs (int), thumbSize (int, px), firstLast (bool)
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$navigation  = $displayData['navigation'] ?? [];
$returnToken = $displayData['returnToken'] ?? '';
$options     = ($displayData['options'] ?? []) + ['position' => true, 'thumbs' => 0, 'thumbSize' => 100, 'firstLast' => false];

if(empty($navigation['total']))
{
  return;
}

$showThumbs    = (int) $options['thumbs'] > 1 && !empty($navigation['items']);
$showFirstLast = $showThumbs && !empty($options['firstLast']);
$thumbSize     = max(50, min(200, (int) $options['thumbSize']));

if(!$showThumbs && empty($options['position']))
{
  return;
}

$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

// Links to the image view and thumbnail urls are already escaped by the router.
$link = static function (object $row) use ($returnToken): string {
  return Route::_(JoomHelper::getViewRoute('image', (int) $row->id, (int) $row->catid) . '&return=' . $returnToken) . '#jg-detail-stage';
};

$chevron = static function (string $direction): string {
  $path = $direction === 'left' ? 'M8 3 3 8l5 5M13 3 8 8l5 5' : 'M3 3l5 5-5 5M8 3l5 5-5 5';

  return '<svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="' . $path . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
};
?>

<nav class="jg-detail__navigation" aria-label="<?php echo $esc(Text::_('COM_JOOMGALLERY_NAVIGATION_ARIA')); ?>" style="--jg-nav-size: <?php echo $thumbSize; ?>px;">
  <?php if($showThumbs) : ?>
    <div class="jg-detail__strip">
      <?php if($showFirstLast) : ?>
        <?php if($navigation['first']) : ?>
          <a class="jg-detail__edge" href="<?php echo $link($navigation['first']); ?>" title="<?php echo $esc(Text::_('COM_JOOMGALLERY_NAVIGATION_FIRST_IMAGE')); ?>" aria-label="<?php echo $esc(Text::_('COM_JOOMGALLERY_NAVIGATION_FIRST_IMAGE')); ?>"><?php echo $chevron('left'); ?></a>
        <?php else : ?>
          <span class="jg-detail__edge is-disabled" aria-hidden="true"><?php echo $chevron('left'); ?></span>
        <?php endif; ?>
      <?php endif; ?>

      <ul class="jg-detail__thumbs">
        <?php foreach($navigation['items'] as $index => $row) : ?>
          <?php $isCurrent = ($index === $navigation['currentIndex']); ?>
          <li data-distance="<?php echo abs($index - $navigation['currentIndex']); ?>">
            <a class="jg-detail__thumb<?php echo $isCurrent ? ' is-current' : ''; ?>" href="<?php echo $link($row); ?>" title="<?php echo $esc($row->title); ?>"<?php echo $isCurrent ? ' aria-current="true"' : ''; ?>>
              <img src="<?php echo JoomHelper::getImg($row, 'thumbnail'); ?>" alt="<?php echo $esc($row->title); ?>" width="<?php echo $thumbSize; ?>" height="<?php echo $thumbSize; ?>" loading="lazy">
            </a>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php if($showFirstLast) : ?>
        <?php if($navigation['last']) : ?>
          <a class="jg-detail__edge" href="<?php echo $link($navigation['last']); ?>" title="<?php echo $esc(Text::_('COM_JOOMGALLERY_NAVIGATION_LAST_IMAGE')); ?>" aria-label="<?php echo $esc(Text::_('COM_JOOMGALLERY_NAVIGATION_LAST_IMAGE')); ?>"><?php echo $chevron('right'); ?></a>
        <?php else : ?>
          <span class="jg-detail__edge is-disabled" aria-hidden="true"><?php echo $chevron('right'); ?></span>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if(!empty($options['position'])) : ?>
    <div class="jg-detail__position small"><?php echo Text::sprintf('COM_JOOMGALLERY_NAVIGATION_POSITION', (int) $navigation['position'], (int) $navigation['total']); ?></div>
  <?php endif; ?>
</nav>
