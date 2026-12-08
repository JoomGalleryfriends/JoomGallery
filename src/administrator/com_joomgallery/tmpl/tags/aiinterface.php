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

use Joomgallery\Component\Joomgallery\Administrator\Helper\ConfigHelper;
use Joomgallery\Component\Joomgallery\Administrator\Helper\JoomHelper;
use Joomgallery\Component\Joomgallery\Administrator\Helper\JSHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

// Configuration
$config = JoomHelper::getService('config');

// Import CSS & JS
$wa = $this->document->getWebAssetManager();
$wa->useStyle('com_joomgallery.admin')
   ->useStyle('com_joomgallery.aiinterface')
   ->useScript('bootstrap.dropdown')
   ->useScript('bootstrap.modal')
   ->useScript('com_joomgallery.aiinterface');

$filter_options = ['formSelector' => '#tagsForm', 'filterButton' => false, 'filtersHidden' => true];
$form_url       = 'index.php?option=com_joomgallery&view=tags&layout=aiinterface&tmpl=component';
$gen_options    = Factory::getApplication()->input->get('gen_options', '', 'raw');

$host_url = $config->get('jg_aiint_host', 'http://localhost/api/v1');
$base_url = parse_url($host_url, PHP_URL_SCHEME) . '://' . parse_url($host_url, PHP_URL_HOST);
$lang     = str_contains('de', Factory::getLanguage()->getTag()) ? 'de' : 'en';
$aiKeys   = ConfigHelper::getAIInterfaceKeys($config);

// Initialize AIinterface
$opts = [
  'prefix' => 'jgai',
  'host' => $host_url,
  'token' => $aiKeys['interface_key'],
  'client_name' => 'JG-Keywording',
  'autoload' => true,
  'configs' => [
    'forceTrailingSlash' => $config->get('jg_aiint_force_slash', 0),
    'version' => JoomHelper::getComponent()->version,
    'def_lang' => Factory::getLanguage()->getTag(),
    'session' => Session::getFormToken(),
    'base_url' => Uri::base(),
    'imagetype' => $config->get('jg_aiint_tags_imagetype', 'detail'),
    'resize' => $config->get('jg_aiint_tags_maxdim', 500),
    'max_parallel' => $config->get('jg_parallelprocesses', 1),
    'case_sensitivity' => $config->get('jg_aiint_tags_casesens', 1),
    'letter_case' => $config->get('jg_aiint_tags_caseupper', 1),
    'api_keys' => $aiKeys['provider_keys'],
  ],
];
$this->document->addScriptOptions('com_joomgallery.aiinterface', $opts);
JSHelper::registerText('com_joomgallery.aiinterface', 'COM_JOOMGALLERY_JS_AIINT_');

$form_url = 'index.php?option=com_joomgallery&view=tags&layout=aiinterface&tmpl=component';

$host_url = $config->get('jg_aiint_host', 'http://localhost/api/v1');
$base_url = parse_url($host_url, PHP_URL_SCHEME) . '://' . parse_url($host_url, PHP_URL_HOST);
$lang     = str_contains('de', Factory::getLanguage()->getTag()) ? 'de' : 'en';

// Tagging URLs
$jgai_urls = [
  'en' => [
    'tokens' => 'pricing',
    'models' => 'ai-models',
  ],
  'de' => [
    'tokens' => 'preise',
    'models' => 'ki-modelle',
  ],
];

// Initialize AIinterface
$opts = [
  'prefix' => 'jgai',
  'host' => $host_url,
  'token' => $aiKeys['interface_key'],
  'client_name' => 'JG-General',
  'autoload' => true,
  'configs' => [
    'forceTrailingSlash' => $config->get('jg_aiint_force_slash', 0),
    'version' => JoomHelper::getComponent()->version,
    'def_lang' => Factory::getLanguage()->getTag(),
    'session' => Session::getFormToken(),
    'base_url' => Uri::base(),
    'imagetype' => $config->get('jg_aiint_tags_imagetype', 'detail'),
    'resize' => $config->get('jg_aiint_tags_maxdim', 500),
    'max_parallel' => $config->get('jg_parallelprocesses', 1),
    'case_sensitivity' => $config->get('jg_aiint_tags_casesens', 1),
    'letter_case' => $config->get('jg_aiint_tags_caseupper', 1),
    'api_keys' => $aiKeys['provider_keys'],
  ],
];
$this->document->addScriptOptions('com_joomgallery.aiinterface', $opts);
JSHelper::registerText('com_joomgallery.aiinterface', 'COM_JOOMGALLERY_JS_AIINT_');

// Images
if(!isset($this->images) || empty($this->images))
{
  $img          = (object) ['id' => 0, 'title' => 'No Image', 'alias' => 'no-image', 'tag_ids' => '', 'tag_titles' => ''];
  $this->images = [$img];
}

// Preserve images selection
if(isset($this->input_cid) && !empty($this->input_cid))
{
  $form_url = $form_url . '&cid=' . rawurlencode($this->input_cid);
}
?>

<?php // Tagging UI ?>
<div class="jg jg-tags-aiinterface">
  <div class="top-controls">
    <div class="interface-btns">
      <h2 class="mb-4"><?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_TITLE'); ?>: <?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_KEYWORDING'); ?> (<?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_TAGGING'); ?>)</h2>
      <button id="jgai-show-account-btn" class="btn btn-outline-primary"><?php echo Text::_('COM_JOOMGALLERY_MY_ACCOUNT'); ?></button>
      <a class="btn btn-outline-primary" target="_blank" href="<?php echo $base_url . '/' . $lang . '/' . $jgai_urls[$lang]['tokens']; ?>"><?php echo Text::_('COM_JOOMGALLERY_AIINT_BUY_TOKENS'); ?></a>
    </div>

    <div class="token-balance card">
      <div class="card-body">
        <h4 class="card-title"><?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_BALANCE'); ?></h4>
        <p class="card-text"><span class="token-value" id="jgai-balance-value">0</span><br><span class="token-text"><?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_TOKENS'); ?></span></p>
      </div>
    </div>
  </div>

  <hr>

  <div class="interface-controls row">
    <h3><?php echo Text::_('COM_JOOMGALLERY_AIINT_AUTO_TITLE'); ?></h3>
    <div class="model-selection col-lg-4">
      <h4 class="title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_CONFIGURE_MODEL'); ?></h4>
      <div class="input-group d-flex">
        <div class="dropdown mb-3 jgai-model">
          <button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_MODEL'); ?>
          </button>
          <ul class="dropdown-menu save-value" id="jgai-models-dropdown" data-save-key="model" data-save-type="dropdown">
            <li><a class="dropdown-item" href="#" data-value="gemma3:4b" aria-selected="true">gemma3:4b (Ollama/Local)</a></li>
            <li><a class="dropdown-item" href="#" data-value="gpt-4.1" aria-selected="false">gpt-4.1 (OpenAI)</a></li>
          </ul>
        </div>
        <div class="dropdown mb-3 jgai-mode">
          <button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <?php echo Text::_('COM_JOOMGALLERY_AIINT_PROMPTING_TITLE'); ?>
          </button>
          <ul class="dropdown-menu save-value" id="jgai-modes-dropdown" data-save-key="mode" data-save-type="dropdown">
            <li><a class="dropdown-item" href="#" data-value="performance" aria-selected="true"><?php echo Text::_('COM_JOOMGALLERY_AIINT_PROMPTING_PERFORMANCE'); ?></a></li>
            <li><a class="dropdown-item" href="#" data-value="advanced" aria-selected="false"><?php echo Text::_('COM_JOOMGALLERY_AIINT_PROMPTING_ADVANCED'); ?></a></li>
          </ul>
        </div>
        <div class="dropdown mb-3 jgai-language">
          <button class="btn btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <?php echo Text::_('JGRID_HEADING_LANGUAGE'); ?>
          </button>
          <ul class="dropdown-menu save-value" id="jgai-langs-dropdown" data-save-key="language" data-save-type="dropdown">
            <li><a class="dropdown-item" href="#" data-value="en" aria-selected="true">English</a></li>
            <li><a class="dropdown-item" href="#" data-value="de" aria-selected="false">Deutsch</a></li>
          </ul>
        </div>
      </div>
      <p class="jgai-current-selection">
        <strong><?php echo Text::_('COM_JOOMGALLERY_AIINT_CURRENT_SELECTION'); ?>:</strong><br>
        <span id="jgai-current-selection-value"></span>
      </p>
      <div class="checkbox input-group mb-4 jgai-privacy">
        <input type="checkbox" id="jgai-privacy-box" name="jgai-privacy-box" value="agree" class="save-value" data-save-key="privacy"<?php echo $config->get('jg_aiint_tags_privacy_checked', 0) ? ' checked' : ''; ?>>
        <label for="jgai-privacy-box"> <?php echo Text::_('COM_JOOMGALLERY_AIINT_PRIVACY_LBL'); ?> *</label><br>
      </div>
      <div class="privacy jgai-privacy">
        <p>* <?php echo Text::_('COM_JOOMGALLERY_AIINT_PRIVACY_DESC'); ?></p>
        <a href="<?php echo $base_url . '/' . $lang . '/' . $jgai_urls[$lang]['models']; ?>" target="_blank"><?php echo Text::_('COM_JOOMGALLERY_AIINT_PRIVACY_LINK'); ?></a>
      </div>
    </div>
    <div class="prompt-settings col-lg-8 row">
      <h4 class="title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_PROMPTING_INPUTS'); ?></h4>
      <div class="manual-keywords col-sm-6">
        <div class="input-group mb-3">
          <input type="text" id="jgai-manual-keywords" class="form-control save-value" data-save-key="manual_keyword_input" aria-describedby="jgai-manual-keywords-btn" placeholder="<?php echo Text::_('COM_JOOMGALLERY_AIINT_MANTAGS_DESC'); ?>">
          <button class="btn btn-outline-secondary" type="button" id="jgai-manual-keywords-btn">⮠</button>
        </div>
        <div class="grid save-value" data-save-key="manual_keywords" data-save-type="keyword-list"></div>
      </div>
      <div class="prompt-inputs col-sm-6">
        <div class="mb-3 save-value" data-save-key="use_exif_location" data-save-type="radio-group">
          <label class="inline" for="jgai-exif-location"><?php echo Text::_('COM_JOOMGALLERY_AIINT_EXIF_LOC_LBL');?></label>
          <?php
            echo LayoutHelper::render(
                'joomla.form.field.radio.switcher',
                [
                  'id'      => 'jgai-exif-location',
                  'name'    => 'jgai_exif_location',
                  'label'   => Text::_('COM_JOOMGALLERY_AIINT_EXIF_LOC_LBL'),
                  'validate' => 'options',
                  'default' => 1,
                  'options' => [(object) ['value' => '0', 'text' => Text::_('JNO')], (object) ['value' => '1', 'text' => Text::_('JYES')]],
                  'dataAttribute' => 'class="inline"', 'value' => '1', 'class' => '', 'disabled' => false, 'readonly' => false, 'onchange' => '',
                ]
            );
          ?>
        </div>

        <div id="jgai-gr-geo-location" class="mb-3 hidden">
          <label class="inline" for="jgai-geo-location"><?php echo Text::_('COM_JOOMGALLERY_AIINT_GEO_LOC_LBL');?></label>
          <input type="text" id="jgai-geo-location" class="form-control save-value" data-save-key="location" placeholder="<?php echo Text::_('COM_JOOMGALLERY_AIINT_GEO_LOC_DESC'); ?>">
        </div>

        <div class="mb-3">
          <label for="jgai-prompt-description" class="form-label"><?php echo Text::_('JGLOBAL_DESCRIPTION'); ?></label>
          <textarea class="form-control save-value" data-save-key="description" placeholder="<?php echo Text::_('COM_JOOMGALLERY_AIINT_DESCRIPTION_DESC'); ?>" id="jgai-prompt-description"></textarea>
        </div>

        <div class="mb-3">
          <label for="jgai-nmb-keywords" class="form-label"><?php echo Text::_('COM_JOOMGALLERY_AIINT_GEN_NMB'); ?></label>
          <input type="number" class="form-control save-value" data-save-key="tag_count" id="jgai-nmb-keywords" value="5">
        </div>

        <button class="btn btn-primary" type="button" id="jgai-keywords-generate-btn"><?php echo Text::_('COM_JOOMGALLERY_AIINT_GEN_KEYWORDS'); ?></button>
      </div>
    </div>
  </div>

  <hr>

  <div class="images-panel">
    <div id="image-message-container" aria-live="polite"></div>
    <?php foreach($this->images as $j => $img) : ?>
      <?php
        $tag_titles = [];
        $tag_ids    = [];
        $first_img  = ($j == 0) ? true : false;
        $last_img   = ($j == \count($this->images) - 1) ? true : false;

        if(!empty($img->tag_ids))
        {
          $tag_titles = array_values(array_filter(array_map('trim', explode(',', $img->tag_titles))));
          $tag_ids    = array_values(array_filter(array_map('trim', explode(',', $img->tag_ids))));
        }

        // Calculate image dimensions
        $strategy         = ['strategy' => 'max-dimension', 'value' => 400];
        [$width, $heigth] = JoomHelper::clcImgDimensions($img->id, 'detail', $strategy);
      ?>
      <div id="jgai-image-panel-<?php echo $j; ?>" class="image-panel" <?php if($j > 0) echo 'style="display: none;"'; ?>>
        <div class="images">
          <h4 class="image-title"><?php echo $this->escape($img->title); ?></h4>
          <img class="image" data-imgid="<?php echo $img->id;?>" src="<?php echo JoomHelper::getImg($img->id, 'detail'); ?>" width="<?php echo $width; ?>" height="<?php echo $heigth; ?>" alt="<?php echo $img->title; ?>">
          <div class="navigation-btn">
            <button class="btn btn-outline-primary" id="jgai-prev-image-btn" <?php if($first_img) echo 'disabled'; ?>><span class="icon-arrow-left-4"></span> <?php echo Text::_('COM_JOOMGALLERY_PREV_IMG'); ?></button>
            <button class="btn btn-outline-primary" id="jgai-next-image-btn" <?php if($last_img) echo 'disabled'; ?>><?php echo Text::_('COM_JOOMGALLERY_NEXT_IMG'); ?> <span class="icon-arrow-right-4"></span></button>
          </div>
        </div>
        <div class="keywords">
          <h4 class="title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_CURRENT_KEYWORDS'); ?></h4>
          <div class="grid">
            <?php foreach($tag_ids as $t => $tag_id) : ?>
              <div class="input-group grid-item">
                <input type="text" id="jgai-keyword-<?php echo $img->id; ?>-<?php echo $tag_id; ?>" class="form-control color-black" aria-describedby="jgai-keyword-<?php echo $img->id; ?>-<?php echo $tag_id; ?>-btn" value="<?php echo $tag_titles[$t]; ?>" disabled>
                <button class="btn btn-outline-secondary" type="button" id="jgai-keyword-<?php echo $img->id; ?>-<?php echo $tag_id; ?>-btn">X</button>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="keyword-footer">
            <div class="keyword-color-legend">
              <h5 class="title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_MEANINGS'); ?></h5>
              <p>
                <button type="button" class="keyword-color-select color-black" data-keyword-color="black"><?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_EXISTING'); ?></button>,
                <button type="button" class="keyword-color-select color-orange" data-keyword-color="orange"><?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_MANUALLY'); ?></button>,
                <button type="button" class="keyword-color-select color-red" data-keyword-color="red"><?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_AUTO'); ?></button>
                <?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_KEYWORDS'); ?>
              </p>
            </div>
            <div class="input-group keyword-delete-controls">
              <div class="dropdown keyword-delete-color-dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle keyword-delete-color-toggle" type="button" data-bs-toggle="dropdown" data-keyword-color="red" aria-expanded="false" aria-label="<?php echo Text::_('COM_JOOMGALLERY_AIINT_DELETE_KEYWORDS'); ?>">
                  <span class="color-square color-square-red"></span>
                </button>
                <ul class="dropdown-menu color-menu">
                  <li>
                    <button class="dropdown-item keyword-delete-color-option" type="button" data-keyword-color="red" aria-label="<?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_AUTO'); ?>" aria-selected="true">
                      <span class="color-square color-square-red"></span>
                    </button>
                  </li>
                  <li>
                    <button class="dropdown-item keyword-delete-color-option" type="button" data-keyword-color="orange" aria-label="<?php echo Text::_('COM_JOOMGALLERY_AIINT_COLOR_MANUALLY'); ?>" aria-selected="false">
                      <span class="color-square color-square-orange"></span>
                    </button>
                  </li>
                  <li>
                    <button class="dropdown-item keyword-delete-color-option" type="button" data-keyword-color="black" aria-label="<?php echo Text::_('COM_JOOMGALLERY_AIINT_ALL_KEYWORDS'); ?>" aria-selected="false">
                      <span class="color-square color-square-black"></span>
                    </button>
                  </li>
                </ul>
              </div>
              <button class="btn btn-danger keyword-delete-btn" type="button"><?php echo Text::_('JACTION_DELETE'); ?></button>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <hr>

  <div class="keywords-panels">
    <h3><?php echo Text::_('COM_JOOMGALLERY_AIINT_MAN_TITLE'); ?></h3>
    <h4 class="title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_MOST_USED_KEYWORDS'); ?></h4>
    <form action="<?php echo Route::_($form_url); ?>" method="post"
      name="tagsForm" id="tagsForm">
      <div class="row">
        <div class="col-md-12">
          <div id="j-main-container" class="j-main-container">
            <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this, 'options' => $filter_options]); ?>
            <button class="btn btn-primary d-none" type="button" id="jgai-add-search-keyword-btn" disabled><?php echo Text::_('COM_JOOMGALLERY_AIINT_ADD_KEYWORD'); ?></button>
            <div class="grid">
                <?php foreach($this->items as $i => $item) : ?>
                  <button id="jgai-keywords-list-<?php echo $this->escape($item->id); ?>-btn" class="btn btn-outline-secondary grid-item"><?php echo $this->escape($item->title); ?></button>
                <?php endforeach; ?>
            </div>
            <div colspan="<?php echo isset($this->items[0]) ? \count(get_object_vars($this->items[0])) : 10; ?>">
              <?php echo $this->pagination->getListFooter(); ?>
            </div>
            <input type="hidden" name="task" value=""/>
            <?php if(isset($this->input_cid) && !empty($this->input_cid)) : ?>
              <input type="hidden" name="cid" value="<?php echo $this->escape($this->input_cid); ?>"/>
            <?php endif; ?>
            <input type="hidden" name="form_submited" value="1"/>
            <input type="hidden" name="gen_options" id="jgai-gen-options" value="<?php echo $this->escape($gen_options); ?>"/>
            <?php echo HTMLHelper::_('form.token'); ?>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<?php // Keyword generation confirmation ?>
<template id="jgai-generation-confirmation"
  data-title="<?php echo Text::_('COM_JOOMGALLERY_AIINT_GEN_KEYWORDS'); ?>"
  data-cancel="<?php echo Text::_('JCANCEL'); ?>"
  data-continue="<?php echo Text::_('COM_JOOMGALLERY_AIINT_CONFIRM_CONTINUE'); ?>"
  data-empty="<?php echo Text::_('COM_JOOMGALLERY_AIINT_CONFIRM_EMPTY'); ?>"
  data-exif="<?php echo Text::_('COM_JOOMGALLERY_AIINT_EXIF_LOC_LBL'); ?>">
  <div>
    <p><?php echo Text::_('COM_JOOMGALLERY_AIINT_CONFIRM_GENERATION'); ?></p>
    <div class="row text-break">
      <?php foreach([
        'model'       => 'COM_JOOMGALLERY_JS_AIINT_MODEL',
        'mode'        => 'COM_JOOMGALLERY_AIINT_PROMPTING_TITLE',
        'language'    => 'JGRID_HEADING_LANGUAGE',
        'keywords'    => 'COM_JOOMGALLERY_AIINT_CONFIRM_MANUAL_KEYWORDS',
        'location'    => 'COM_JOOMGALLERY_AIINT_CONFIRM_LOCATION',
        'description' => 'JGLOBAL_DESCRIPTION',
        'count'       => 'COM_JOOMGALLERY_AIINT_GEN_NMB',
      ] as $setting => $label) : ?>
        <div class="col-sm-4 fw-bold"><?php echo Text::_($label); ?></div>
        <div class="col-sm-8 mb-2" data-setting="<?php echo $setting; ?>"></div>
      <?php endforeach; ?>
    </div>
  </div>
</template>

<?php // Progress and Summary Modal ?>
<div id="jgai-modal-generate" class="jg joomla-modal modal fade" role="dialog" tabindex="-1">
  <div class="modal-dialog level-2 modal-lg jviewport-width60">
    <div class="modal-content">
      <div class="modal-header">
        <h3 id="jgai-progress-title" class="modal-title"><?php echo Text::_('COM_JOOMGALLERY_AIINT_GEN_KEYWORDS'); ?></h3>
        <button type="button" class="btn-close novalidate" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body jviewport-width60">
        <?php // Icon ?>
        <div class="row mb-2 header-icon container-fluid">
          <div><span class="fa fa-images"></span></div>
        </div>
        <?php // Progress Bars ?>
        <div id="jgai-progress-section" class="container-fluid d-none">
          <div class="mb-4">
            <label class="form-label fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_IMAGE_PREP'); ?></label>
            <div class="progress" style="height: 24px;">
              <div id="jgai-progress-fetch-bar" class="progress-bar progress-bar-striped progress-bar-animated"
                   role="progressbar" style="width: 0%;" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                0 / <?php echo \count($this->images); ?>
              </div>
            </div>
            <div class="small text-muted mt-1" id="jgai-progress-fetch-text"><?php echo Text::_('COM_JOOMGALLERY_PENDING'); ?>...</div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_KEYWORD_GEN'); ?></label>
            <div class="progress" style="height: 24px;">
              <div id="jgai-progress-generate-bar" class="progress-bar bg-success progress-bar-striped progress-bar-animated"
                  role="progressbar" style="width: 0%;" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                0 / <?php echo \count($this->images); ?>
              </div>
            </div>
            <div class="small text-muted mt-1" id="jgai-progress-generate-text"><?php echo Text::_('COM_JOOMGALLERY_PENDING'); ?>...</div>
          </div>
        </div>
        <?php // Summary ?>
        <div id="jgai-summary-section" class="container-fluid d-none">
          <h3 class="mb-3"><?php echo Text::_('COM_JOOMGALLERY_AIINT_SUM_GEN'); ?></h3>
          <div class="row align-items-center mb-4">
            <div class="col-auto">
              <div id="jgai-summary-status"
                  class="rounded-circle d-flex align-items-center justify-content-center"
                  style="width:64px;height:64px;">
                <span id="jgai-summary-status-icon" class="text-white fs-3"></span>
              </div>
            </div>
            <div class="col">
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold">Successful images</div>
                <div class="col-sm-8" id="jgai-summary-success"></div>
              </div>
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold">Failed images</div>
                <div class="col-sm-8" id="jgai-summary-failed"></div>
              </div>
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold">AI Model used</div>
                <div class="col-sm-8" id="jgai-summary-model"></div>
              </div>
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold">Created Keywords</div>
                <div class="col-sm-8">
                  <span id="jgai-summary-keywords"></span>
                  <a href="#" id="jgai-summary-keywords-toggle" class="ms-1 d-none"
                    data-show-all="<?php echo Text::_('COM_JOOMGALLERY_SHOW_ALL'); ?>"
                    data-show-less="<?php echo Text::_('COM_JOOMGALLERY_SHOW_LESS'); ?>"></a>
                </div>
              </div>
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_ELAPSED_TIME'); ?></div>
                <div class="col-sm-8" id="jgai-summary-elapsed-time"></div>
              </div>
              <div class="row mb-2">
                <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_AVG_REQUEST_TIME'); ?></div>
                <div class="col-sm-8" id="jgai-summary-average-request-time"></div>
              </div>
            </div>
          </div>
          <div id="jgai-summary-failed-section" class="mt-3 d-none">
            <h5 class="text-danger"><?php echo Text::_('COM_JOOMGALLERY_AIINT_FAILED_IMGS'); ?></h5>
            <ul id="jgai-summary-failed-list" class="list-group list-group-flush small"></ul>
          </div>
          <hr>
          <h3 class="mb-3"><?php echo Text::_('COM_JOOMGALLERY_AIINT_SUM_INT'); ?></h3>
          <div class="row mb-2">
            <div class="col-sm-6 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_TOKENS_MODEL'); ?></div>
            <div class="col-sm-6" id="jgai-summary-model-tokens"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-6 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_TOKENS_INT'); ?></div>
            <div class="col-sm-6" id="jgai-summary-service-tokens"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-6 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_INFRACTIONS'); ?></div>
            <div class="col-sm-6" id="jgai-summary-infractions"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-6 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_NEW_BALANCE'); ?></div>
            <div class="col-sm-6" id="jgai-summary-balance"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo Text::_('JLIB_HTML_BEHAVIOR_CLOSE'); ?></button>
      </div>
    </div>
  </div>
</div>

<?php // User Account Modal ?>
<div id="jgai-modal-account" class="jg joomla-modal modal fade" role="dialog" tabindex="-1">
  <div class="modal-dialog level-2 modal-lg jviewport-width60">
    <div class="modal-content">
      <div class="modal-header">
        <h3 id="jgai-account-title" class="modal-title"><?php echo Text::_('COM_JOOMGALLERY_USER_ACCOUNT'); ?></h3>
        <button type="button" class="btn-close novalidate" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body jviewport-width60">
        <div id="jgai-progress-section" class="container-fluid">
          <div class="row mb-2 header-icon">
            <div><span class="fa fa-user-group"></span></div>
          </div>
          <h3 class="mb-3"><?php echo Text::_('COM_JOOMGALLERY_AIINT_CON_INTERFACE'); ?></h3>
          <div class="row mb-2">
            <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_CONFIG_AIINT_HOST_LABEL'); ?></div>
            <div class="col-sm-8" id="jgai-modal-account-host"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_MODELS_SUPPORT'); ?></div>
            <div class="col-sm-8" id="jgai-modal-account-models"></div>
          </div>
          <hr>
          <h3 class="mb-3"><?php echo Text::_('COM_JOOMGALLERY_MY_ACCOUNT'); ?></h3>
          <div class="row mb-2">
            <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_AIINT_REG_EMAIL'); ?></div>
            <div class="col-sm-8" id="jgai-modal-account-mail"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_JS_AIINT_TOKEN_BALANCE'); ?></div>
            <div class="col-sm-8" id="jgai-modal-account-balance"></div>
          </div>
          <div class="row mb-2">
            <div class="col-sm-4 fw-bold"><?php echo Text::_('COM_JOOMGALLERY_INFRACTIONS'); ?></div>
            <div class="col-sm-8" id="jgai-modal-account-infractions"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?php echo Text::_('JLIB_HTML_BEHAVIOR_CLOSE'); ?></button>
      </div>
    </div>
  </div>
</div>
