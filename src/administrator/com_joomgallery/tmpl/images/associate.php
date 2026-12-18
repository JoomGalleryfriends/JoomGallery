<?php
/**
 * *********************************************************************************
 *    @package    com_joomgallery                                                 **
 *    @author     JoomGallery::ProjectTeam <team@joomgalleryfriends.net>          **
 *    @copyright  2008 - 2026  JoomGallery::ProjectTeam                           **
 *    @license    GNU General Public License version 3 or later                   **
 * *********************************************************************************
 */

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') || die;
// phpcs:enable PSR1.Files.SideEffects

use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;

$wa = $this->document->getWebAssetManager();
$wa->useStyle('com_joomgallery.admin');

$languages = LanguageHelper::getContentLanguages(false, false, null, 'ordering', 'asc');
?>

<div class="jg-associate-unassociated">
  <h2><?php echo Text::_('COM_JOOMGALLERY_ASSOCIATE_TITLE'); ?></h2>

  <?php if(empty($this->items)) : ?>
    <div class="alert alert-info">
      <?php echo Text::_('COM_JOOMGALLERY_ASSOCIATE_NO_IMAGES'); ?>
    </div>
  <?php else : ?>
    <p>
      <?php echo Text::sprintf('COM_JOOMGALLERY_ASSOCIATE_FOUND_GROUPS', (int) $this->total); ?>
    </p>

    <form action="index.php?option=com_joomgallery&task=images.saveBatch" method="post">

      <?php foreach($this->items as $item) : ?>
        <div class="card mb-4">
          <div class="card-header">
            <div class="d-flex align-items-start gap-3">
              <div class="flex-shrink-0">
                <img
                  src="<?php echo JoomHelper::getImg((int) $item->id, 'thumbnail'); ?>"
                  alt="<?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?>"
                  style="width: 100px; height: 100px; object-fit: contain;"
                  class="img-thumbnail"
                >
              </div>

              <div class="flex-grow-1">
                <div class="mb-2">
                  <strong>
                    <?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?>
                  </strong>
                  <span class="text-muted">
                    (ID: <?php echo (int) $item->id; ?>,
                    <?php echo htmlspecialchars($item->language, ENT_QUOTES, 'UTF-8'); ?>)
                  </span>
                </div>

                <div class="mb-1">
                  <strong><?php echo Text::_('JFIELD_ALIAS_LABEL'); ?>:</strong>
                  <?php echo htmlspecialchars($item->alias ?: '—', ENT_QUOTES, 'UTF-8'); ?>
                </div>

                <div>
                  <strong><?php echo Text::_('JGLOBAL_DESCRIPTION'); ?>:</strong>
                  <div class="text-muted">
                    <?php if(trim((string) $item->description) !== '') : ?>
                      <?php echo nl2br(htmlspecialchars($item->description, ENT_QUOTES, 'UTF-8')); ?>
                    <?php else : ?>
                      —
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="card-body">
            <?php foreach($languages as $language) : ?>
              <?php if($language->lang_code === $item->language) : ?>
                <?php continue; ?>
              <?php endif; ?>

              <?php
                $existing = $item->translations[$language->lang_code] ?? null;
                $langCode = htmlspecialchars($language->lang_code, ENT_QUOTES, 'UTF-8');
                $fieldId  = (int) $item->id . '-' . $langCode;
              ?>

              <fieldset class="border rounded p-3 mb-3">
                <legend class="float-none w-auto px-2">
                  <?php echo htmlspecialchars($language->title, ENT_QUOTES, 'UTF-8'); ?>
                </legend>

                <div class="row">
                  <div class="col-md-6 mb-3">
                    <label
                      class="form-label"
                      for="title-<?php echo $fieldId; ?>"
                    >
                      <?php echo Text::_('JGLOBAL_TITLE'); ?> *
                    </label>
                    <input
                      type="text"
                      class="form-control"
                      id="title-<?php echo $fieldId; ?>"
                      <?php if($existing) : ?>
                        value="<?php echo htmlspecialchars($existing->title, ENT_QUOTES, 'UTF-8'); ?>"
                        readonly
                      <?php else : ?>
                        name="translations[<?php echo (int) $item->id; ?>][<?php echo $langCode; ?>][title]"
                        value=""
                      <?php endif; ?>
                    >
                  </div>

                  <div class="col-md-6 mb-3">
                    <label
                      class="form-label"
                      for="alias-<?php echo $fieldId; ?>"
                    >
                      <?php echo Text::_('JFIELD_ALIAS_LABEL'); ?>
                    </label>
                    <input
                      type="text"
                      class="form-control"
                      id="alias-<?php echo $fieldId; ?>"
                      <?php if($existing) : ?>
                        value="<?php echo htmlspecialchars($existing->alias, ENT_QUOTES, 'UTF-8'); ?>"
                        readonly
                      <?php else : ?>
                        name="translations[<?php echo (int) $item->id; ?>][<?php echo $langCode; ?>][alias]"
                        value=""
                      <?php endif; ?>
                    >
                  </div>
                </div>

                <div class="mb-3">
                  <label
                    class="form-label"
                    for="description-<?php echo $fieldId; ?>"
                  >
                    <?php echo Text::_('JGLOBAL_DESCRIPTION'); ?>
                  </label>
                  <textarea
                    class="form-control"
                    id="description-<?php echo $fieldId; ?>"
                    rows="3"
                    <?php if($existing) : ?>
                      readonly
                    <?php else : ?>
                      name="translations[<?php echo (int) $item->id; ?>][<?php echo $langCode; ?>][description]"
                    <?php endif; ?>
                  ><?php echo $existing ? htmlspecialchars($existing->description, ENT_QUOTES, 'UTF-8') : ''; ?></textarea>
                </div>
              </fieldset>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <?php echo HTMLHelper::_('form.token'); ?>

      <button type="submit" class="btn btn-primary" name="save" value="1">
        <?php echo Text::_('JTOOLBAR_APPLY'); ?>
      </button>

      <button type="submit" class="btn btn-secondary" name="save2" value="1">
        <?php echo Text::_('JTOOLBAR_SAVE'); ?>
      </button>
    </form>
    <?php
      $itemsPerPage = 10;
      $totalPages   = (int) ceil($this->total / $itemsPerPage);
      $currentPage  = (int) floor($this->pagination->limitstart / $itemsPerPage);
    ?>

    <?php if($totalPages > 1) : ?>
      <nav aria-label="Pagination">
        <ul class="pagination">
          <?php for($page = 0; $page < $totalPages; $page++) : ?>
            <li class="page-item <?php echo $page === $currentPage ? 'active' : ''; ?>">
              <?php if($page === $currentPage) : ?>
                <span class="page-link">
                  <?php echo $page + 1; ?>
                </span>
              <?php else : ?>
                <a
                  class="page-link"
                  href="index.php?option=com_joomgallery&amp;view=associate&amp;limitstart=<?php echo $page * $itemsPerPage; ?>"
                >
                  <?php echo $page + 1; ?>
                </a>
              <?php endif; ?>
            </li>
          <?php endfor; ?>
        </ul>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</div>
