// JoomGallery AIinterface class //
import { Sema } from 'async-sema';
import JoomlaDialog from 'joomla.dialog'

class AIinterface {
  // Settings
  name = 'JoomGallery AI Interface';
  prefix = 'jgai';
  host = 'localhost';
  systemLang = 'en';
  configs = {};
  lang = {};
  forceTrailingSlash = false;
  apiKeys = {};

  // Data from API
  token = '';
  info = {};
  balance = 0;
  models = [];
  modes = [];
  providers = {'localhost': 'Local', 'ollama' : 'Ollama/Local'};

  // Request info
  selected_model = 'gemma3:4b';
  selected_mode = 'performance';
  selected_lang = this.systemLang;
  client_name = 'JG-General';
  client_version = '1.0.0';

  // Image panel
  current_image = 0;
  generationRunning = false;

  constructor(prefix, host, token, client_name, configs, lang) {
    if (prefix) this.prefix = prefix;
    if (host) this.host = host;
    if (token) this.token = token;
    if (client_name) this.client_name = client_name;
    if (configs) this.configs = configs;
    if (lang) this.lang = lang;

    this.name = this.lang.COM_JOOMGALLERY_JS_AIINT_TITLE ?? 'JoomGallery AI Interface';

    // Detect language
    if(this.configs.def_lang) {
      if (this.configs.def_lang.includes('de')) this.systemLang = 'de';
    }

    // Detect client version
    if(this.configs.version) {
      this.client_version = this.configs.version;
    }

    // Detect trailing slash Settings
    if(this.configs.forceTrailingSlash) {
      this.forceTrailingSlash = this.configs.forceTrailingSlash;
    }

    // Detect api keys Settings
    if(this.configs.api_keys) {
      this.apiKeys = this.configs.api_keys;
    }
  }

  sanitizeUrl(url) {
    const hasQuery = url.includes('?');
    const hadTrailingSlash = /\/$/.test(url);

    // Collapse multiple slashes except after "http(s):"
    url = url.replace(/([^:])\/{2,}/g, "$1/");

    // Remove trailing slashes
    url = url.replace(/\/+$/g, "");

    if (!hasQuery && (hadTrailingSlash || this.forceTrailingSlash)) url += "/";

    return url;
  }

  capitalize(str) {
    return str ? str.charAt(0).toUpperCase() + str.slice(1) : '';
  }

  urlEncode(s) {
    return encodeURIComponent(String(s));
  }

  addHeader(headers = {}, addContentType = true) {
    const h = { ...headers };

    if (addContentType && !Object.prototype.hasOwnProperty.call(h, 'Content-Type')) {
      h['Content-Type'] = 'application/json';
    }
    if (!Object.prototype.hasOwnProperty.call(h, 'X-Client-Name')) {
      h['X-Client-Name'] = this.client_name;
    }
    if (!Object.prototype.hasOwnProperty.call(h, 'X-Client-Version')) {
      h['X-Client-Version'] = this.client_version;
    }

    return h;
  }

  logRequestErrors(url, headers, msg) {
    // Keep it similar to Lua logger intent
    console.debug("[JGAIInterface] Request failed");
    console.debug("URL:", url);
    console.debug("Message:", msg);
    console.debug("Headers:", headers);
  }

  parseJsonResponse(txt, status, statusText) {
    if (!txt) {
      return { success: false, status: status, message: statusText || "", messages: [], data: null };
    }

    // Clean JSON response (your old check was startsWith('{"success"'))
    const trimmed = txt.trim();

    // Catch Errors, warnings from API script
    if (txt.includes("Fatal error") || txt.includes("Warning") || txt.includes("Notice")) {
      return { success: false, status: status, message: statusText, messages: [ "Errors or warnings detected in response." ], data: txt };
    }
    else
    {
      try {
        const obj = JSON.parse(trimmed);

        // If API wraps JSON inside obj.data as string (your old code did JSON.parse(res.data))
        if (obj && typeof obj.data === "string") {
          try {
            obj.data = JSON.parse(obj.data);
          } catch {
            // leave as string if it isn't JSON
          }
        }

        return {success: true, status: status, message: statusText, messages: [], data: obj};
      } catch {
        // fall through to other heuristics
      }
    }

    // Unknown non-JSON response
    return { success: false, status: status, message: statusText, messages: ["Unknown non-JSON response."], data: txt };
  }

  addProviders(services) {
    for (const service of services || []) {
      if(service.value) {
        this.providers[service.value] = service.name;
      }
    }
  }

  buildTables(array, mapping) {
    const items = [];
    for (const rec of array || []) {
      const opts = {};
      for (const key of mapping.options || []) {
        opts[key] = rec[key];
      }

      items.push({
        value: String(rec[mapping.value] ?? "").toLowerCase(),
        title: rec[mapping.title],
        options: opts,
      });
    }
    return items;
  }

  buildModelTitles(models) {
    for (const m of models || []) {
      const provKey = (m.options && m.options.service) ? String(m.options.service) : "";
      const providerName = this.providers[provKey.toLowerCase()] || provKey;
      const baseName = m.value || m.title;
      m.title = `${baseName} (${providerName})`;
    }
  }

  summarizeModels(models) {
    const services = new Map(); // friendly -> [values]
    const order = [];

    for (const m of models || []) {
      let provider = (m.options && m.options.service) ? String(m.options.service) : "unknown";
      provider = provider.toLowerCase();

      const friendly = this.providers[provider] || provider;

      if (!services.has(friendly)) {
        services.set(friendly, []);
        order.push(friendly);
      }
      services.get(friendly).push(m.value);
    }

    const lines = order.map((prov) => `<strong>${prov}:</strong> ${services.get(prov).join(", ")}`);
    return { summary: lines.join("<br>"), providerCount: order.length };
  }

  getProvider(model, models = this.models) {
    const m = (models || []).find((x) => String(x.value).toLowerCase() === String(model).toLowerCase());
    return m?.options?.service;
  }

  getModelTitle(model, models = this.models) {
    const m = (models || []).find((x) => String(x.value).toLowerCase() === String(model).toLowerCase());
    return m?.title ?? model;
  }

  findAPIkey(model, models = this.models) {
    const m = (models || []).find((x) => String(x.value).toLowerCase() === String(model).toLowerCase());
    if (!m) return undefined;

    const provKey = (m.options && m.options.service) ? String(m.options.service) : "";
    const provLower = provKey.toLowerCase();

    if (provLower === "localhost" || provLower === "ollama") return "";

    const key = this.apiKeys?.[provLower];

    if (!key) {
      return false;
    }

    return key;
  }

  // --- DOM Helpers ----
  addEventListenerDropdown(el) {
    const dropdown = el.closest('ul');

    el.addEventListener('click', function (e) {
      e.preventDefault();

      // remove active + aria-selected from all
      dropdown.querySelectorAll('.dropdown-item').forEach(item => {
        item.classList.remove('active');
        item.setAttribute('aria-selected', 'false');
      });

      // add to clicked
      this.classList.add('active');
      this.setAttribute('aria-selected', 'true');
    });
  }

  toggleHideElement(selector, hide = null) {
    const element = document.querySelector(selector);

    if (!element) {
      return;
    }

    if (hide === null) {
      element.classList.toggle('hidden');
    } else {
      element.classList.toggle('hidden', hide);
    }
  }

  addListElements(selector, items) {
    let dropdown = document.getElementById(this.prefix + selector);
    dropdown.innerHTML = '';

    // in case items contains a property called data, unpack it
    if(items?.data) {
      items = items.data;
    }

    items.forEach((item, index) => {
      let value, title, link;

      if (item && typeof item === 'object' && !Array.isArray(item)) {
        value = item.value ?? String(item).toLowerCase();
        title = item.title ?? this.capitalize(String(item.value ?? ''));
        link = item.link ?? '#';

        if (!value && item.title) {
          value = item.title.toLowerCase();
        }
        if (!title && item.value) {
          title = this.capitalize(String(item.value));
        }
      } else {
        const str = String(item);
        value = str.toLowerCase();
        title = this.capitalize(str);
        link = '#';
      }

      const li = document.createElement('li');
      const a = document.createElement('a');
      a.className = 'dropdown-item';
      a.href = link;
      a.dataset.value = value;
      a.textContent = title;

      // mark first item selected
      if (index === 0) {
        a.classList.add('active');
        a.setAttribute('aria-selected', 'true');
      } else {
        a.setAttribute('aria-selected', 'false');
      }

      li.appendChild(a);
      dropdown.appendChild(li);

      // install event listeners on a element
      this.addEventListenerDropdown(a);
    });
  }

  getSelectedListElement(selector) {
    const selected = document.querySelector(`#${selector} [aria-selected="true"]`);
    return selected ? selected.dataset.value : null;
  }

  getSavedElementValue(element) {
    switch (element.dataset.saveType) {
      case 'dropdown':
        return element.querySelector('[aria-selected="true"]')?.dataset.value ?? null;

      case 'keyword-list':
        return Array.from(element.querySelectorAll('button'))
          .map((button) => button.textContent.trim())
          .filter(Boolean);

      case 'radio-group':
        return element.querySelector('input[type="radio"]:checked')?.value ?? null;

      default:
        if (element instanceof HTMLInputElement && element.type === 'checkbox') {
          return element.checked;
        }

        return 'value' in element ? element.value : null;
    }
  }

  setSavedElementValue(element, value) {
    switch (element.dataset.saveType) {
      case 'dropdown': {
        const selectedValue = String(value);
        const items = Array.from(element.querySelectorAll('.dropdown-item'));

        if (!items.some((item) => item.dataset.value === selectedValue)) {
          break;
        }

        items.forEach((item) => {
          const selected = item.dataset.value === selectedValue;
          item.classList.toggle('active', selected);
          item.setAttribute('aria-selected', String(selected));
        });
        break;
      }

      case 'keyword-list':
        element.innerHTML = '';

        if (Array.isArray(value)) {
          value.map((keyword) => String(keyword).trim()).filter(Boolean).forEach((keyword) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline-primary';
            button.textContent = keyword;
            button.addEventListener('click', function () {
              this.remove();
            });
            element.appendChild(button);
          });
        }
        break;

      case 'radio-group':
        const inputs = Array.from(element.querySelectorAll('input[type="radio"]'));

        if (!inputs.some((input) => input.value === String(value))) {
          break;
        }

        inputs.forEach((input) => {
          input.checked = input.value === String(value);
        });
        break;

      default:
        if (element instanceof HTMLInputElement && element.type === 'checkbox') {
          element.checked = value === true;
        } else if ('value' in element && (typeof value === 'string' || typeof value === 'number')) {
          element.value = String(value);
        }
    }
  }

  saveGenerationOptions() {
    const field = document.getElementById(`${this.prefix}-gen-options`);

    if (!field) {
      return;
    }

    const options = {};

    document.querySelectorAll('.jg-tags-aiinterface .save-value[data-save-key]').forEach((element) => {
      options[element.dataset.saveKey] = this.getSavedElementValue(element);
    });

    field.value = JSON.stringify(options);
  }

  preselectUserLanguage() {
    const dropdown = document.getElementById(this.prefix + '-langs-dropdown');
    const normalize = (value) => String(value ?? '').trim().replace(/_/g, '-').toLowerCase();
    const userLanguage = normalize(this.configs.def_lang);

    if (!dropdown || !userLanguage) {
      return;
    }

    const items = Array.from(dropdown.querySelectorAll('.dropdown-item'));
    const baseLanguage = userLanguage.split('-')[0];
    const match = items.find((item) => normalize(item.dataset.value) === userLanguage)
      || items.find((item) => normalize(item.dataset.value) === baseLanguage)
      || items.find((item) => normalize(item.dataset.value).split('-')[0] === baseLanguage);

    if (match) {
      this.setSavedElementValue(dropdown, match.dataset.value);
    }
  }

  restoreGenerationOptions() {
    const field = document.getElementById(`${this.prefix}-gen-options`);

    if (!field?.value) {
      return false;
    }

    let options;

    try {
      options = JSON.parse(field.value);
    } catch (error) {
      console.warn('[AIinterface] Ignoring invalid saved generation options.', error);
      field.value = '';
      return false;
    }

    if (!options || typeof options !== 'object' || Array.isArray(options)) {
      field.value = '';
      return false;
    }

    document.querySelectorAll('.jg-tags-aiinterface .save-value[data-save-key]').forEach((element) => {
      const key = element.dataset.saveKey;

      if (Object.prototype.hasOwnProperty.call(options, key)) {
        this.setSavedElementValue(element, options[key]);
      }
    });

    return true;
  }

  updateSelectionSummary() {
    const output = document.getElementById(`${this.prefix}-current-selection-value`);

    if (!output) {
      return;
    }

    const model = document.querySelector(`#${this.prefix}-models-dropdown [aria-selected="true"]`);
    const mode = this.getSelectedListElement(`${this.prefix}-modes-dropdown`);
    const language = this.getSelectedListElement(`${this.prefix}-langs-dropdown`);
    const values = [
      model?.textContent.trim(),
      this.capitalize(mode),
      this.capitalize(language),
    ].filter(Boolean);

    output.textContent = values.join(', ');
  }

  getManualKeywords(container) {
    const keywords = [];
    const grid = container?.querySelector('.manual-keywords .grid');

    if (!grid) {
      return keywords;
    }

    grid.querySelectorAll('button').forEach((btn) => {
      const keyword = btn.innerText.trim();
      if (keyword) {
        keywords.push(keyword);
      }
    });

    return keywords;
  }

  getPanelPositionByImageId(imageId) {
  let pos = 0;

  document.querySelectorAll('.images-panel .image-panel').forEach((panel) => {
    const imageEl = panel.querySelector('img.image');

    if (imageEl && imageEl.getAttribute('data-imgid') == imageId) {
      const match = panel.getAttribute('id')?.match(/-image-panel-(\d+)$/);
      pos = match ? parseInt(match[1], 10) : 0;
    }
  });

  return pos;
  }

  manualKeywords(el, event) {
    event.preventDefault();

    const txtField = document.getElementById(`${this.prefix}-manual-keywords`);
    const keywords = txtField.value
      .split(',')
      .map(item => item.trim())
      .filter(item => item !== '');

    const grid = el.parentElement.parentElement.querySelector('.grid');

    const existingKeywords = Array.from(grid.querySelectorAll('button')).map(
      btn => btn.textContent.trim().toLowerCase()
    );

    keywords.forEach(keyword => {
      if (existingKeywords.includes(keyword.toLowerCase())) {
        return;
      }

      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-outline-primary';
      button.textContent = keyword;

      button.addEventListener('click', function () {
        this.remove();
      });

      grid.appendChild(button);
    });

    txtField.value = '';
  }

  parseExifRational(value) {
    if (typeof value === 'number') {
      return Number.isFinite(value) ? value : null;
    }

    if (typeof value !== 'string') {
      return null;
    }

    const rational = value.trim();

    if (!rational) {
      return null;
    }

    if (!rational.includes('/')) {
      const number = Number(rational);

      return Number.isFinite(number) ? number : null;
    }

    const [numerator, denominator] = rational.split('/').map(Number);

    if (!Number.isFinite(numerator) || !Number.isFinite(denominator) || denominator === 0) {
      return null;
    }

    return numerator / denominator;
  }

  convertExifGpsCoordinate(value, reference) {
    const parts = Array.isArray(value) ? value : String(value ?? '').split(',');

    if (parts.length !== 3) {
      return null;
    }

    const degrees = this.parseExifRational(parts[0]);
    const minutes = this.parseExifRational(parts[1]);
    const seconds = this.parseExifRational(parts[2]);

    if (degrees === null || minutes === null || seconds === null) {
      return null;
    }

    let coordinate = degrees + (minutes / 60) + (seconds / 3600);
    const normalizedReference = String(reference ?? '').toUpperCase();

    if (normalizedReference === 'S' || normalizedReference === 'W') {
      coordinate *= -1;
    }

    // Six decimal places provide sub-metre precision and keep the API payload
    // independent of the camera-specific EXIF rational representation.
    return Number(coordinate.toFixed(6));
  }

  extractGpsCoordinates(payload) {
    const gps = payload?.data?.imgmetadata?.exif?.GPS;

    if (!gps) {
      return null;
    }

    const latitude  = this.convertExifGpsCoordinate(gps.GPSLatitude, gps.GPSLatitudeRef);
    const longitude = this.convertExifGpsCoordinate(gps.GPSLongitude, gps.GPSLongitudeRef);

    if (
      latitude === null ||
      longitude === null ||
      latitude < -90 ||
      latitude > 90 ||
      longitude < -180 ||
      longitude > 180
    ) {
      return null;
    }

    return {latitude, longitude};
  }

  async getGpsCoordinates(panels) {
    const useExif = document.querySelector('input[name="jgai_exif_location"]:checked')?.value === '1';

    // Use EXIF data
    if (useExif) {

      if (!panels) {
        return null;
      }

      const panelList = Array.from(panels);

      if (panelList.length === 0) {
        return null;
      }

      const headers = {
        'X-CSRF-Token': this.configs.session
      };

      for (const panel of panelList) {
        const imageId = panel.querySelector('img.image')?.getAttribute('data-imgid');

        const variables = new URLSearchParams({
          option: 'com_joomgallery',
          view: 'image',
          id: String(imageId),
          format: 'json'
        });

        const url = this.sanitizeUrl(`${this.configs.base_url}/index.php?${variables.toString()}`);

        const response = await this.sendGet(url, headers);

        if (!response?.success || !response?.data) {
          // Not successful. Try the next image.
          console.warn(`[AIinterface] Could not fetch EXIF GPS data for image ${imageId}:`, response?.message);
          continue;
        }

        const coordinates = this.extractGpsCoordinates(response.data);

        if (!coordinates) {
          // No valid gps data. Try the next image.
          console.debug(`[AIinterface] No valid EXIF GPS coordinates found in the image ${imageId}.`);
          continue;
        }

        console.debug(`[AIinterface] Using EXIF GPS coordinates from image ${imageId}.`, coordinates);

        // Immediately exit the method after the first valid result.
        return coordinates;
      };

      console.debug('[AIinterface] No valid EXIF GPS coordinates found in any image.');

      return null;
    }

    // Use the user input field
    const input = document.getElementById(`${this.prefix}-geo-location`);

    if (!input) {
      return null;
    }

    const value = input.value.trim();

    if (!value) {
      return null;
    }

    // Expected format:
    // 47.143471, 8.432966
    const parts = value.split(',');

    if (parts.length !== 2) {
      return null;
    }

    const latitude  = Number(parts[0].trim());
    const longitude = Number(parts[1].trim());

    if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
      return null;
    }

    return {latitude, longitude};
  }

  updateImageNavigation() {
    const panels = document.querySelectorAll('.image-panel');
    const prevBtn = document.querySelector(`#${this.prefix}-prev-image-btn`);
    const nextBtn = document.querySelector(`#${this.prefix}-next-image-btn`);

    panels.forEach((panel, index) => {
      panel.style.display = index === this.current_image ? '' : 'none';
    });

    if (prevBtn) prevBtn.disabled = this.current_image === 0;
    if (nextBtn) nextBtn.disabled = this.current_image === panels.length - 1;
  }

  prevImage(el, event) {
    event.preventDefault();

    if (this.current_image > 0) {
      this.current_image--;
      this.updateImageNavigation();
    }
  }

  nextImage(el, event) {
    event.preventDefault();

    const panels = document.querySelectorAll('.image-panel');
    if (this.current_image < panels.length - 1) {
      this.current_image++;
      this.updateImageNavigation();
    }
  }

  async addKeywordsToImg(imgPos, keywords, color = 'black') {
    if (!Array.isArray(keywords) || !keywords.length) {
      console.log('Try to add keywords, but no keywords provided.');
      return;
    }

    // Get the panel
    const panel = document.querySelector(`#${this.prefix}-image-panel-${imgPos}`);
    if (!panel) {
      console.log(`Try to add keywords, but image panel at position ${imgPos} not found.`)
      return;
    }

    // Get the grid
    const grid = panel.querySelector('.grid');
    if (!grid) return;

    // Get image id from data attribute
    const imgID = panel.querySelector('.image').getAttribute('data-imgid');

    // Store keywords to image (ajax call)
    if(!(await this.storeKeywords(imgID, keywords, 'add')))
    {
      const keywords_str = keywords.join(', ');
      Joomla.renderMessages({ error: [`${this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_STORE_ERROR} ${this.lang.COM_JOOMGALLERY_JS_AIINT_KEYWORDS}: ${keywords_str}`] }, '#image-message-container');
      return;
    }

    // Collect existing keywords (case-insensitive)
    const existingKeywords = Array.from(
      grid.querySelectorAll('input[type="text"]')
    ).map(input => input.value.trim().toLowerCase());

    keywords.forEach((keyword, index) => {
      const value = keyword.trim();
      if (!value) return;

      // Skip duplicates
      if (existingKeywords.includes(value.toLowerCase())) return;

      // Generate a simple tag_id (you can replace this logic if needed)
      const tagId = Date.now() + '-' + index;

      // Create wrapper
      const wrapper = document.createElement('div');
      wrapper.className = 'input-group grid-item';

      // Create input
      const input = document.createElement('input');
      input.type = 'text';
      input.className = 'form-control color-' + color;
      input.value = value;
      input.disabled = true;

      const inputId = `${this.prefix}-keyword-${imgID}-${tagId}`;
      input.id = inputId;

      // Create button
      const button = document.createElement('button');
      button.className = 'btn btn-outline-secondary';
      button.type = 'button';
      button.id = `${inputId}-btn`;
      button.textContent = 'X';

      // Add eventlistener to button
      button.addEventListener('click', (e) => this.removeKeyword(button, e));

      // Accessibility link
      input.setAttribute('aria-describedby', button.id);

      // Append elements
      wrapper.appendChild(input);
      wrapper.appendChild(button);
      grid.appendChild(wrapper);

      // Track to prevent duplicates within same call
      existingKeywords.push(value.toLowerCase());
    });
  }

  async remKeywordsFromImg(imgPos, keywords) {
    if (!Array.isArray(keywords) || !keywords.length) {
      console.log('Try to remove keywords, but no keywords provided.');
      return false;
    }

    // Get the panel
    const panel = document.querySelector(`#${this.prefix}-image-panel-${imgPos}`);
    if (!panel) {
      console.log(`Try to remove keywords, but image panel at position ${imgPos} not found.`)
      return false;
    }

    // Get the grid
    const grid = panel.querySelector('.grid');
    if (!grid) return false;

    // Get image id from data attribute
    const imgID = panel.querySelector('.image').getAttribute('data-imgid');

    // Store keywords to image (ajax call)
    if(!(await this.storeKeywords(imgID, keywords, 'remove')))
    {
      const keywords_str = keywords.join(', ');
      Joomla.renderMessages({ error: [`${this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_REMOVE_ERROR} ${this.lang.COM_JOOMGALLERY_JS_AIINT_KEYWORDS}: ${keywords_str}`] }, '#image-message-container');
      return false;
    }

    // Get all existing keywords
    const existingKeywords = Array.from(grid.querySelectorAll('input[type="text"]'));

    keywords.forEach((keyword, index) => {
      const value = keyword.trim();
      if (!value) return;

      // Remove existing ones
      const el = existingKeywords.find(input => input.value.trim() === value);
      if (el) {

        el.parentElement.remove();
      }
    });

    return true;
  }

  addKeyword(el, event) {
    event.preventDefault();

    const keywords = [el.innerText.trim()];
    const pos      = this.current_image;
    this.addKeywordsToImg(pos, keywords, 'orange');
  }

  addSearchKeyword(el, event) {
    event.preventDefault();

    const search = document.getElementById('filter_search');
    const keyword = search?.value.trim();

    if (!keyword) {
      return;
    }

    this.addKeywordsToImg(this.current_image, [keyword], 'orange');
  }

  removeKeyword(el, event) {
    event.preventDefault();

    const inputID  = el.id.replace(/-btn$/, "");
    const input    = document.getElementById(inputID);
    const keywords = [input.value.trim()];
    const pos      = this.current_image;

    this.remKeywordsFromImg(pos, keywords);
  }

  selectKeywordDeleteColor(el, event) {
    event.preventDefault();

    const panel = el.closest('.image-panel');
    this.setKeywordDeleteColor(panel, el.dataset.keywordColor);
  }

  setKeywordDeleteColor(panel, color) {
    const toggle = panel?.querySelector('.keyword-delete-color-toggle');
    const selectedSquare = toggle?.querySelector('.color-square');

    if (!toggle || !selectedSquare || !['orange', 'red', 'black'].includes(color)) {
      return;
    }

    toggle.dataset.keywordColor = color;
    selectedSquare.className = `color-square color-square-${color}`;

    panel.querySelectorAll('.keyword-delete-color-option').forEach((option) => {
      option.setAttribute('aria-selected', String(option.dataset.keywordColor === color));
    });
  }

  async deleteKeywordsByColor(el, event) {
    event.preventDefault();

    const panel = el.closest('.image-panel');
    const toggle = panel?.querySelector('.keyword-delete-color-toggle');
    const grid = panel?.querySelector('.keywords .grid');

    if (!panel || !toggle || !grid || panel.style.display === 'none') {
      return;
    }

    const color = toggle.dataset.keywordColor;
    const selector = color === 'black'
      ? 'input[type="text"]'
      : `input[type="text"].color-${color}`;
    const keywords = Array.from(grid.querySelectorAll(selector))
      .map((input) => input.value.trim())
      .filter(Boolean);

    if (!keywords.length) {
      return;
    }

    el.disabled = true;

    try {
      await this.remKeywordsFromImg(this.current_image, keywords);
    } finally {
      el.disabled = false;
    }
  }

  async showAccount(el, event) {
    event.preventDefault();

    // Create models list
    const models = this.summarizeModels(this.models);

    // Fetch user info
    await this.getInfo();

    // Add content to modal
    document.getElementById(`${this.prefix}-modal-account-host`).textContent = this.sanitizeUrl(this.host);
    document.getElementById(`${this.prefix}-modal-account-models`).innerHTML = models.summary;
    document.getElementById(`${this.prefix}-modal-account-mail`).textContent = this.info.email;
    document.getElementById(`${this.prefix}-modal-account-balance`).textContent = this.balance;
    document.getElementById(`${this.prefix}-modal-account-infractions`).textContent = this.info.infractions;

    this.showModal('account');
  }

  async testConnection(el, event) {
    if (event) event.preventDefault();

    const url = this.sanitizeUrl(this.host);

    // Test ping
    const ping = await this.sendGet(url);

    if(ping.data !== "PING") {

      const title = this.lang.COM_JOOMGALLERY_JS_AIINT_CONN_FAILED_TITLE ?? 'Connection failed';
      const msg   = this.lang.COM_JOOMGALLERY_JS_AIINT_CONN_FAILED_TEXT + url;

      JoomlaDialog.alert(msg, title)
      .then(() => {
        console.log('Connection to "' + url + '" failed. Check your AI Interface host URL.');
      });
    } else {
      const info = await this.getInfo();

      if(info.status == 200) {
        const title = this.lang.COM_JOOMGALLERY_JS_AIINT_SUCCESS_TITLE ?? 'Success';
        const msg   = this.lang.COM_JOOMGALLERY_JS_AIINT_SUCCESS_TEXT + '  ' + url;

        JoomlaDialog.alert(msg, title)
      } else {
        const title = this.lang.COM_JOOMGALLERY_JS_AIINT_AUTH_FAILED_TITLE ?? 'Failed';
        const msg   = this.lang.COM_JOOMGALLERY_JS_AIINT_AUTH_FAILED_TEXT + '  ' + url;

        JoomlaDialog.alert(msg, title)
        .then(() => {
          console.log('Authentication to "' + url + '" failed. Check your AI Interface API-Key. Make sure your account in the AI Interface is up and running.');
        });
      }
    }
  }

  confirmKeywordGeneration(manualKeywords) {
    const template = document.getElementById(this.prefix + '-generation-confirmation');
    const content = template.content.firstElementChild.cloneNode(true);
    const selectedTitle = (name) => document.querySelector(
      '#' + this.prefix + '-' + name + '-dropdown [aria-selected="true"]'
    )?.textContent.trim() ?? '';
    const useExif = document.querySelector('input[name="jgai_exif_location"]:checked')?.value === '1';
    const values = {
      model: selectedTitle('models'),
      mode: selectedTitle('modes'),
      language: selectedTitle('langs'),
      keywords: manualKeywords.join(', '),
      location: useExif ? template.dataset.exif : document.getElementById(this.prefix + '-geo-location')?.value,
      description: document.getElementById(this.prefix + '-prompt-description')?.value,
      count: document.getElementById(this.prefix + '-nmb-keywords')?.value
    };

    Object.entries(values).forEach(([key, value]) => {
      content.querySelector('[data-setting="' + key + '"]').textContent = value || template.dataset.empty;
    });

    return new Promise((resolve) => {
      let confirmed = false;
      const popup = new JoomlaDialog();
      popup.popupType = 'inline';
      popup.classList.add('joomla-dialog-confirm');
      popup.width = '560px';
      popup.popupContent = content.outerHTML;
      popup.textHeader = template.dataset.title;
      popup.popupButtons = [{
        label: template.dataset.cancel,
        className: 'button button-secondary btn btn-outline-secondary',
        onClick: () => popup.close()
      }, {
        label: template.dataset.continue,
        onClick: () => {
          confirmed = true;
          popup.close();
        }
      }];
      popup.addEventListener('joomla-dialog:close', () => {
        popup.destroy();
        resolve(confirmed);
      }, { once: true });
      popup.show();
    });
  }

  async keywordsGenerate(el, event) {
    event.preventDefault();

    // Get required data from UI
    this.selected_model = this.getSelectedListElement(`${this.prefix}-models-dropdown`);
    this.selected_mode  = this.getSelectedListElement(`${this.prefix}-modes-dropdown`);
    this.selected_lang  = this.getSelectedListElement(`${this.prefix}-langs-dropdown`);
    let panels = document.querySelectorAll('.images-panel .image-panel');
    const manualKeywords = this.getManualKeywords(el.parentElement?.parentElement);

    if (!panels.length) {
      Joomla.renderMessages({ error: [this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_NO_PANELS_ERROR] }, '#image-message-container');
      return;
    }

    // Check that privacy terms are agreed
    const isChecked = document.getElementById(`${this.prefix}-privacy-box`).checked;
    if (!isChecked) {
      Joomla.renderMessages({ error: [this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_PRIVACY_ERROR] }, '#image-message-container');
      return;
    }

    if (this.generationRunning) {
      return;
    }

    this.generationRunning = true;
    el.disabled = true;

    try {
    if (!await this.confirmKeywordGeneration(manualKeywords)) {
      return;
    }

    const processStartedAt = performance.now();

    // Create statistics object
    const stats = {
      total: panels.length,

      // Fetching base64 image
      fetchDone: 0,
      fetchSuccess: 0,
      fetchFailed: 0,

      // Fetching base64 image
      generateDone: 0,
      generateSuccess: 0,
      generateFailed: 0,

      createdKeywords: new Set(),
      modelTokens: 0,
      serviceTokens: 0,
      infractions: 0,
      generationRequestSeconds: 0,
      generationRequestImages: 0
    };

    // Create the options object
    const options = {
      confidence_values: false,
      model: this.selected_model,
      predefined_tags: manualKeywords,
      prompt_mode: this.selected_mode,
      service: this.getProvider(this.selected_model),
      language: this.selected_lang,
      suggested_topic: document.getElementById(`${this.prefix}-prompt-description`)?.value ?? '',
      tag_count: document.getElementById(`${this.prefix}-nmb-keywords`)?.value ?? '',
      token_count: true
    };

    // Add GPS coordinates if available
    const gps = await this.getGpsCoordinates(panels);

    if (gps !== null) {
      options.gps = gps;
    }

    this.showModal('generate');
    this.showProgressSection();

    this.updateImageFetchProgress(stats.total, 0, 0, 0, stats.total);
    this.updateKeywordGenerationProgress(1, 0, 0, 0, 1);

    const workerCount = Math.max(1, Number(this.configs.max_parallel || 1));
    const batchSize = this.getGenerationBatchSize();
    const panelList = Array.from(panels);
    const failedItems = [];
    const lockOwner = this.createGenerationLockOwner();

    for (let offset = 0; offset < panelList.length; offset += batchSize) {
      const batchPanels = panelList.slice(offset, offset + batchSize);
      const { results: fetchedResults } = await this.processImagesWithSema(batchPanels, workerCount, stats);

      fetchedResults
        .filter((result) => !result?.success)
        .forEach((result, index) => {
          failedItems.push({
            id: result?.id ?? `fetch-${offset + index}`,
            error: result?.message || 'Image fetch failed'
          });
        });

      const images = fetchedResults
        .filter((item) => item?.success && item?.data)
        .map((item) => ({
          id: item.id,
          base64_data: item.data
        }));

      if (!images.length) {
        continue;
      }

      const requestBatches = this.splitImagesByGenerationPayloadSize(images, options);

      for (const requestImages of requestBatches) {
        const estimatedSeconds = await this.getGenerationTime(requestImages, this.selected_model);
        await this.waitForGenerationLock(lockOwner);
        const heartbeat = this.startGenerationLockHeartbeat(lockOwner);

        try {
          if (estimatedSeconds > 0) {
            this.startKeywordGenerationProgressTimer(estimatedSeconds);
          }

          const generationStartedAt = performance.now();
          const response = await this.genKeywords(null, requestImages, options);
          const generationDurationSeconds = (performance.now() - generationStartedAt) / 1000;
          stats.generationRequestSeconds += generationDurationSeconds;
          stats.generationRequestImages += requestImages.length;

          requestImages.forEach((image) => {
            console.log(`Image with ID ${image.id}: ${generationDurationSeconds.toFixed(2)} sec`);
          });

          this.stopKeywordGenerationProgressTimer();

          if (!response?.success || !response?.data) {
            stats.generateFailed += requestImages.length;
            requestImages.forEach((image) => {
              failedItems.push({
                id: image.id,
                error: response?.message || this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_GENERATE_ERROR || 'Keyword generation failed.'
              });
            });
          } else {
            const processed = await this.processKeywordResults(response, stats);

            Object.entries(processed.errors || {}).forEach(([id, item]) => {
              failedItems.push({ id, error: item.error });
            });
          }
        } finally {
          window.clearInterval(heartbeat);
          this.stopKeywordGenerationProgressTimer();
          await this.releaseGenerationLock(lockOwner);
        }

        stats.generateDone = stats.generateSuccess + stats.generateFailed;
        const done = stats.generateDone + stats.fetchFailed;
        this.updateKeywordGenerationProgress(
          stats.total,
          done,
          stats.generateSuccess,
          stats.generateFailed + stats.fetchFailed,
          Math.max(0, stats.total - done)
        );
      }
    }

    this.stopKeywordGenerationProgressTimer();
    this.updateKeywordGenerationProgress(
      stats.total,
      stats.total,
      stats.generateSuccess,
      stats.generateFailed + stats.fetchFailed,
      0
    );

    const elapsedSeconds = (performance.now() - processStartedAt) / 1000;
    const averageRequestSeconds = stats.generationRequestImages > 0
      ? stats.generationRequestSeconds / stats.generationRequestImages
      : 0;

    // Fetch the post-generation balance before rendering the summary.
    const balanceResponse = await this.getTokens();
    const newBalance = balanceResponse?.data?.balance ?? balanceResponse?.balance;

    if (newBalance !== undefined) {
      document.getElementById(`${this.prefix}-balance-value`).textContent = String(newBalance);
    }

    this.renderGenerateSummary({
      successImages: stats.generateSuccess,
      failedImages: stats.generateFailed + stats.fetchFailed,
      modelTitle: this.getModelTitle(this.selected_model),
      keywords: Array.from(stats.createdKeywords),
      modelTokens: stats.modelTokens,
      serviceTokens: stats.serviceTokens,
      infractions: stats.infractions,
      newBalance: newBalance ?? '-',
      elapsedSeconds,
      averageRequestSeconds,
      failedItems
    });

    } catch (error) {
      this.stopKeywordGenerationProgressTimer();
      Joomla.renderMessages({
        error: [error instanceof Error ? error.message : String(error)]
      }, '#image-message-container');
    } finally {
      this.generationRunning = false;
      el.disabled = false;
    }
  }

  getGenerationBatchSize() {
    const configuredSize = Number(this.configs.resize || 500);
    const imageSize = Number.isFinite(configuredSize) && configuredSize > 0 ? configuredSize : 500;
    const targetPixelBudget = 10 * 500 * 500;

    return Math.max(1, Math.min(25, Math.floor(targetPixelBudget / (imageSize * imageSize))));
  }

  getGenerationPayloadTargetBytes() {
    // Keep two MiB of headroom below a commonly configured 8 MiB request limit.
    return 6 * 1024 * 1024;
  }

  getJsonByteSize(value) {
    return new TextEncoder().encode(JSON.stringify(value)).byteLength;
  }

  buildKeywordGenerationRequestBody(images, options = {}) {
    const usedModel = options.model || this.selected_model || this.default_model;

    return {
      api_key: this.findAPIkey(usedModel, this.models),
      options,
      images
    };
  }

  splitImagesByGenerationPayloadSize(images, options = {}) {
    const targetBytes = this.getGenerationPayloadTargetBytes();
    const batches = [];
    let batch = [];

    images.forEach((image) => {
      const candidate = [...batch, image];
      const candidateBytes = this.getJsonByteSize(
        this.buildKeywordGenerationRequestBody(candidate, options)
      );

      if (batch.length > 0 && candidateBytes > targetBytes) {
        batches.push(batch);
        batch = [image];
      } else {
        batch = candidate;
      }
    });

    if (batch.length > 0) {
      const batchBytes = this.getJsonByteSize(
        this.buildKeywordGenerationRequestBody(batch, options)
      );

      if (batchBytes > targetBytes && batch.length === 1) {
        console.warn(
          `[AIinterface] Image ${batch[0].id} creates a ${(batchBytes / 1024 / 1024).toFixed(2)} MiB request and must be sent alone.`
        );
      }

      batches.push(batch);
    }

    return batches;
  }

  createGenerationLockOwner() {
    if (window.crypto?.randomUUID) {
      return window.crypto.randomUUID();
    }

    return `${Date.now()}-${Math.random().toString(16).slice(2)}`;
  }

  async requestGenerationLock(action, owner) {
    const url = this.sanitizeUrl(
      `${this.configs.base_url}/index.php?option=com_joomgallery&task=image.ajaxtagsgeneratelock`
    );
    const formData = new FormData();
    formData.append('action', action);
    formData.append('owner', owner);

    const response = await this.sendPost(url, formData, {
      'X-CSRF-Token': this.configs.session
    });
    let envelope = response?.data;

    // Joomla may return JsonResponse using text/html, so sendPost cannot rely
    // on the Content-Type header to parse it automatically.
    if (typeof envelope === 'string') {
      try {
        envelope = JSON.parse(envelope);
      } catch {
        throw new Error('The generation lock returned an invalid response.');
      }
    }

    const payload = envelope?.data ?? envelope;

    if (!response?.success || !payload || envelope?.success === false) {
      throw new Error(envelope?.message || response?.message || 'Could not update the generation lock.');
    }

    return payload;
  }

  async waitForGenerationLock(owner) {
    const maxAttempts = 3;

    for (let attempt = 1; attempt <= maxAttempts; attempt++) {
      const lock = await this.requestGenerationLock('acquire', owner);

      if (lock.acquired) {
        return;
      }

      if (attempt < maxAttempts) {
        const retryAfter = Math.max(1, Number(lock.retry_after || 2));
        await new Promise((resolve) => window.setTimeout(resolve, retryAfter * 1000));
      }
    }

    throw new Error('Keyword generation is already active in another browser tab. Please try again after it has finished.');
  }

  async cleanupStaleGenerationLock() {
    try {
      await this.requestGenerationLock('cleanup', '');
    } catch (error) {
      console.warn('[AIinterface] Could not clean up a stale generation lock:', error);
    }
  }

  startGenerationLockHeartbeat(owner) {
    return window.setInterval(() => {
      this.requestGenerationLock('renew', owner).catch((error) => {
        console.warn('[AIinterface] Could not renew generation lock:', error);
      });
    }, 30000);
  }

  async releaseGenerationLock(owner) {
    try {
      await this.requestGenerationLock('release', owner);
    } catch (error) {
      console.warn('[AIinterface] Could not release generation lock; it will expire automatically:', error);
    }
  }

  async processImagesWithSema(panels, workerCount = 1, stats) {
    const sema = new Sema(workerCount);
    const panelList = Array.from(panels);
    const results = new Array(panelList.length);

    let nextIndex = 0;
    let successCount = 0;
    let failedCount = 0;

    const runWorkerLoop = async () => {
      while (true) {
        const currentIndex = nextIndex++;
        if (currentIndex >= panelList.length) {
          break;
        }

        await sema.acquire();
        const panel = panelList[currentIndex];

        try {
          const fetched = await this.fetchImageAsBase64(panel);
          results[currentIndex] = fetched;

          stats.fetchDone++;

          if (fetched.success && fetched.data) {
            stats.fetchSuccess++;
            successCount++;
          } else {
            stats.fetchFailed++;
            failedCount++;
          }

          this.updateImageFetchProgress(
            stats.total,
            stats.fetchDone,
            stats.fetchSuccess,
            stats.fetchFailed,
            stats.total - stats.fetchDone
          );
        } catch (error) {
          results[currentIndex] = {
            success: false,
            id: null,
            status: 0,
            message: error instanceof Error ? error.message : String(error),
            data: null
          };

          stats.fetchDone++;
          stats.fetchFailed++;
          failedCount++;

          this.updateImageFetchProgress(
            stats.total,
            stats.fetchDone,
            stats.fetchSuccess,
            stats.fetchFailed,
            stats.total - stats.fetchDone
          );
        } finally {
          sema.release();
        }
      }
    };

    const workerTotal = Math.min(workerCount, panelList.length);
    const promises = [];

    for (let i = 0; i < workerTotal; i++) {
      promises.push(runWorkerLoop());
    }

    await Promise.allSettled(promises);

    return {
      results,
      successCount,
      failedCount
    };
  }

  async processKeywordResults(response, stats) {
    const payload = response?.data ?? {};
    const results = payload?.results ?? [];

    if (!response?.success) {
      return {
        success: false,
        errors: {
          '0': {
            status: response?.status ?? 0,
            error: response?.message || 'Keyword generation request to API failed.'
          }
        }
      };
    }

    if (response.status !== 200 || !Array.isArray(results) || results.length < 1) {
      return {
        success: false,
        errors: {
          '0': {
            status: payload?.status ?? response?.status ?? 0,
            error: response?.message || 'API returned no valid result.'
          }
        }
      };
    }

    const errors = {};

    for (const result of results) {
      if (payload?.status !== 1 || result.error) {
        stats.generateFailed++;

        errors[String(result.id ?? stats.generateFailed)] = {
          status: payload?.status ?? response?.status ?? 0,
          error: result.error || 'Unknown generation error'
        };

        continue;
      }

      const keywords = (result.tags || [])
        .map((tag) => tag?.name?.trim())
        .filter(Boolean);

      keywords.forEach((kw) => stats.createdKeywords.add(kw));
      stats.modelTokens += Number(result.model_tokens ?? payload.model_tokens ?? 0);
      stats.serviceTokens += Number(result.service_tokens ?? payload.service_tokens ?? 0);
      stats.infractions = Number(payload.total_infractions ?? stats.infractions ?? 0);

      const imageId = result.id ?? null;
      const pos = imageId !== null ? this.getPanelPositionByImageId(imageId) : 0;
      await this.addKeywordsToImg(pos, keywords, 'red');

      stats.generateSuccess++;
    }

    return {
      success: Object.keys(errors).length === 0,
      errors
    };
  }

  // --- Generation Modal Helpers ----
  showModal(type) {
    const modalEl = document.getElementById(`${this.prefix}-modal-${type}`);
    if (!modalEl || typeof bootstrap === 'undefined' || !bootstrap.Modal) {
      console.error('Bootstrap Modal is not available.');
      return;
    }

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl, {
      backdrop: 'static',
      keyboard: false
    });

    modal.show();
  }

  showProgressSection() {
    document.getElementById(`${this.prefix}-progress-section`)?.classList.remove('d-none');
    document.getElementById(`${this.prefix}-summary-section`)?.classList.add('d-none');
  }

  showSummarySection() {
    document.getElementById(`${this.prefix}-progress-section`)?.classList.add('d-none');
    document.getElementById(`${this.prefix}-summary-section`)?.classList.remove('d-none');
  }

  updateImageFetchProgress(total, done, success, failed, pending) {
    const bar = document.getElementById(`${this.prefix}-progress-fetch-bar`);
    const text = document.getElementById(`${this.prefix}-progress-fetch-text`);

    if (!bar) return;

    const percent = Math.round((done / total) * 100);

    bar.style.width = percent + '%';
    bar.setAttribute('aria-valuenow', percent);
    bar.textContent = `${done} / ${total}`;

    text.textContent = `${this.lang.COM_JOOMGALLERY_JS_AIINT_PREPARED}: ${success}, ${this.lang.COM_JOOMGALLERY_JS_AIINT_FAILED}: ${failed}`;

    console.log(`[AIinterface] Keyword image fetch progress: total=${total}, success=${success}, failed=${failed}, pending=${pending}`);
  }

  updateKeywordGenerationProgress(total, done, success, failed, pending) {
    const bar = document.getElementById(`${this.prefix}-progress-generate-bar`);
    const text = document.getElementById(`${this.prefix}-progress-generate-text`);

    if (!bar) return;

    const safeTotal = total > 0 ? total : 1;
    const safeDone = Math.max(0, Math.min(done, safeTotal));
    const percent = Math.round((safeDone / safeTotal) * 100);

    bar.style.width = percent + '%';
    bar.setAttribute('aria-valuenow', String(percent));
    bar.textContent = `${percent}%`;

    text.textContent = `Estimated progress: ${percent}%`;

    console.log(`[AIinterface] Keyword generation progress: total=${total}, done=${done}, success=${success}, failed=${failed}, pending=${pending}`);
  }

  startKeywordGenerationProgressTimer(totalSeconds) {
    this.stopKeywordGenerationProgressTimer();

    const duration = Math.max(1, Number(totalSeconds) || 1);
    const startedAt = Date.now();

    this._generationProgressTimer = window.setInterval(() => {
      const elapsedSeconds = (Date.now() - startedAt) / 1000;
      const ratio = Math.min(elapsedSeconds / duration, 0.95); // stop at 95% until real response arrives
      const done = ratio;
      const success = ratio;
      const failed = 0;

      this.updateKeywordGenerationProgress(1, done, success, failed, 1 - done);
    }, 200);
  }

  stopKeywordGenerationProgressTimer() {
    if (this._generationProgressTimer) {
      window.clearInterval(this._generationProgressTimer);
      this._generationProgressTimer = null;
    }
  }

  finishKeywordGenerationProgressTimer() {
    this.stopKeywordGenerationProgressTimer();
    this.updateKeywordGenerationProgress(1, 1, 1, 0, 0);
  }

  renderGenerateSummary(summary) {
    this.showSummarySection();

    const box  = document.getElementById(`${this.prefix}-summary-status`);
    const icon = document.getElementById(`${this.prefix}-summary-status-icon`);

    // Get success and failed numbers
    const success = summary.successImages ?? 0;
    const failed  = summary.failedImages ?? 0;

    // Change icon
    box.classList.remove('jgai-status-success', 'jgai-status-failed');
    if (failed === 0) {
      box.classList.add('jgai-status-success');
      icon.textContent = '✓';
    } else if (success === 0) {
      box.classList.add('jgai-status-failed');
      icon.textContent = '✕';
    } else {
      box.classList.add('jgai-status-warning');
      icon.textContent = '?';
    }

    // Generate list of failed images
    this.renderFailedImages(summary.failedItems);

    // Add summary content to table
    document.getElementById(`${this.prefix}-summary-success`).textContent = success;
    document.getElementById(`${this.prefix}-summary-failed`).textContent = failed;
    document.getElementById(`${this.prefix}-summary-model`).textContent = summary.modelTitle ?? summary.model ?? '-';
    this.renderSummaryKeywords(summary.keywords || []);
    document.getElementById(`${this.prefix}-summary-elapsed-time`).textContent = `${Number(summary.elapsedSeconds || 0).toFixed(2)} sec`;
    document.getElementById(`${this.prefix}-summary-average-request-time`).textContent = `${Number(summary.averageRequestSeconds || 0).toFixed(2)} sec`;
    document.getElementById(`${this.prefix}-summary-model-tokens`).textContent = summary.modelTokens ?? 0;
    document.getElementById(`${this.prefix}-summary-service-tokens`).textContent = summary.serviceTokens ?? 0;
    document.getElementById(`${this.prefix}-summary-infractions`).textContent = summary.infractions ?? 0;
    document.getElementById(`${this.prefix}-summary-balance`).textContent = summary.newBalance ?? '-';
  }

  renderSummaryKeywords(keywords = []) {
    const keywordList = Array.isArray(keywords) ? keywords : [];
    const previewLimit = 4;
    const text = document.getElementById(`${this.prefix}-summary-keywords`);
    const toggle = document.getElementById(`${this.prefix}-summary-keywords-toggle`);

    if (!text || !toggle) {
      return;
    }

    if (keywordList.length <= previewLimit) {
      text.textContent = keywordList.join(', ') || '-';
      toggle.classList.add('d-none');
      toggle.onclick = null;
      return;
    }

    let expanded = false;
    const update = () => {
      text.textContent = expanded
        ? keywordList.join(', ')
        : `${keywordList.slice(0, previewLimit).join(', ')}, ...`;
      toggle.textContent = expanded ? toggle.dataset.showLess : toggle.dataset.showAll;
      toggle.setAttribute('aria-expanded', String(expanded));
    };

    toggle.classList.remove('d-none');
    toggle.onclick = (event) => {
      event.preventDefault();
      expanded = !expanded;
      update();
    };
    update();
  }

  renderFailedImages(items = []) {
    const section = document.getElementById(`${this.prefix}-summary-failed-section`);
    const list    = document.getElementById(`${this.prefix}-summary-failed-list`);

    list.innerHTML = '';

    if (!items.length) {
      section.classList.add('d-none');
      return;
    }

    section.classList.remove('d-none');

    items.forEach(item => {
      const li = document.createElement('li');
      li.className = 'list-group-item text-danger';

      li.textContent = `${this.lang.COM_JOOMGALLERY_JS_AIINT_IMAGE}-ID ${item.id}: ${item.error}`;

      list.appendChild(li);
    });
  }

  // --- HTTP -------
  async sendGet(url, headers) {
    // Add default headers
    headers = this.addHeader(headers, false);

    // Set request parameters
    let params = {
      method: 'GET',
      cache: 'default',
      credentials: 'same-origin',
      redirect: 'follow',
      referrerPolicy: 'no-referrer-when-downgrade',
      headers: headers
    };

    // Perform the fetch request
    let response;
    try {
      response = await fetch(url, params);
    } catch (e) {
      const msg = `Network error: ${String(e)}`;
      this.logRequestErrors(url, headers, msg);
      return { success: false, status: 0, message: msg, messages: [], data: null };
    }

    // Resolve promise as text string
    let txt = await response.text();

    if (!response.ok) {
      // Catch network error
      const msg = `HTTP ${response.status} ${response.statusText}`;
      this.logRequestErrors(url, headers, msg);
      return {success: false, status: response.status, message: msg, messages: [txt], data: null};
    }

    // Detect response content type (NOT request header)
    const responseContentType = response.headers.get('content-type') || '';

    // JSON response
    if (responseContentType.includes('application/json')) {
      return this.parseJsonResponse(txt, response.status, response.statusText);
    }

    // Plain text (base64 etc.)
    return {
      success: true,
      status: response.status,
      message: response.statusText,
      messages: [],
      data: txt
    };
  }

  async sendPost(url, bodyObjOrString, headers = {}) {
    headers = this.addHeader(headers);

    const contentType = headers["Content-Type"] || headers["content-type"] || "";
    let body = '';

    if(bodyObjOrString instanceof FormData)
    {
      body = bodyObjOrString;

      // Let the browser set multipart/form-data with boundary
      delete headers["Content-Type"];
      delete headers["content-type"];
    }
    else if(contentType.includes("application/json"))
    {
      body =
        typeof bodyObjOrString === "string"
          ? bodyObjOrString
          : JSON.stringify(bodyObjOrString ?? {});
    }
    else if(contentType.includes("application/x-www-form-urlencoded"))
    {
      body =
        typeof bodyObjOrString === "string"
          ? bodyObjOrString
          : new URLSearchParams(bodyObjOrString ?? {}).toString();
    }
    else
    {
      // Fallback: keep strings as-is, stringify plain objects
      body =
        typeof bodyObjOrString === "string"
          ? bodyObjOrString
          : JSON.stringify(bodyObjOrString ?? {});
    }

    const params = {
      method: "POST",
      cache: "default",
      redirect: "follow",
      referrerPolicy: "no-referrer-when-downgrade",
      headers,
      body,
    };

    let response;
    try {
      response = await fetch(url, params);
    } catch (e) {
      const msg = `Network error: ${String(e)}`;
      this.logRequestErrors(url, headers, msg);
      return { success: false, status: 0, message: msg, messages: [], data: null };
    }

    const txt = await response.text();

    if (!response.ok) {
      const msg = `HTTP ${response.status} ${response.statusText}`;
      this.logRequestErrors(url, headers, msg);
      return { success: false, status: response.status, message: msg, messages: [txt], data: null };
    }

    // Detect response content type (NOT request header)
    const responseContentType = response.headers.get('content-type') || '';

    // JSON response
    if (responseContentType.includes('application/json')) {
      return this.parseJsonResponse(txt, response.status, response.statusText);
    }

    // Plain text (base64 etc.)
    return {
      success: true,
      status: response.status,
      message: response.statusText,
      messages: [],
      data: txt
    };
  }

  async storeKeywords(imgId, keywords, action) {
    const url = this.sanitizeUrl(`${this.configs.base_url}/index.php?option=com_joomgallery&task=image.ajaxsavetags`);

    const headers = {
      'Content-Type': 'application/json',
      'X-CSRF-Token': this.configs.session
    };

    const formData = new FormData();
    formData.append('id', imgId);
    formData.append('action', action);

    keywords.forEach(keyword => {
      formData.append('keywords[]', keyword);
    });

    const res = await this.sendPost(url, formData, headers);

    if(!res.success) {
      console.log(res.error);
      console.log(res.data);

      if(action == 'add') {
        Joomla.renderMessages({'error':['Tags could not be added to image.']}, '#image-message-container');
      } else if(action == 'remove') {
        Joomla.renderMessages({'error':['Tags could not be removed from image.']}, '#image-message-container');
      }
    }
    else {
      if(action == 'add') {
        Joomla.renderMessages({'success':['Tags successfully stored to image.']}, '#image-message-container');
      } else if(action == 'remove') {
        Joomla.renderMessages({'success':['Tags successfully deleted from image.']}, '#image-message-container');
      }
    }

    return res.success
  }

  async fetchImageAsBase64(panel) {
    const imgEl = panel.querySelector('img.image');

    if (!imgEl) {
      return {
        success: false,
        status: null,
        message: 'No image element found in panel.',
        messages: [],
        data: null
      };
    }

    const imgID = imgEl.getAttribute('data-imgid');

    const variables = new URLSearchParams({
      id: imgID,
      type: this.configs.imagetype ?? '',
      base64: 1,
      resize: this.configs.resize ?? 0,
      resize_type: 3
    });

    const urlBase64 = this.sanitizeUrl(
      `${this.configs.base_url}/index.php?option=com_joomgallery&view=image&format=raw&${variables.toString()}`
    );

    const headersBase64 = {
      'X-CSRF-Token': this.configs.session
    };

    const res = await this.sendGet(urlBase64, headersBase64);

    if (!res.success) {
      return {
        success: false,
        id: imgID,
        message: res.message || 'Image fetch failed.',
        data: null,
      };
    }

    return {
      success: true,
      id: imgID,
      message: 'OK',
      data: res.data,
    };
  }

  // --- API endpoints ----
  async getInfo(e) {
    if (e) e.preventDefault();

    const route = "users/info";
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const headers = {
      "Authorization": `Bearer ${this.token}`,
      "Content-Type": "application/json",
    };

    const data = await this.sendGet(url, headers);

    if (data?.data?.email) {
      this.info = data.data;
    } else if (data?.email) {
      this.info = data;
    }

    return data;
  }

  async getTokens(e) {
    if (e) e.preventDefault();

    const route = "/users/balance";
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const headers = {
      "Authorization": `Bearer ${this.token}`,
      "Content-Type" : "application/json"
    }

    const data = await this.sendGet(url, headers);

    if (data?.data?.balance !== undefined) {
      this.balance = data.data.balance;
    } else if (data?.balance !== undefined) {
      this.balance = data.balance;
    }

    return data;
  }

  async getLanguages(e) {
    if (e) e.preventDefault();

    const route = "/tags/languages";
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const headers = {
      "Authorization": `Bearer ${this.token}`,
      "Content-Type" : "application/json"
    }

    const data = await this.sendGet(url, headers);

    if (data?.data?.languages) {
      this.languages = data.data.languages;
    } else if (data?.languages) {
      this.languages = data.languages;
    }

    return data;
  }

  async getModels(e) {
    if (e) e.preventDefault();

    const route = "tags/models";
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const headers = {
      "Authorization": `Bearer ${this.token}`,
      "Content-Type": "application/json",
    };

    const data = await this.sendGet(url, headers);

    // Post-processing
    // If API returns {models:[{name,service,privacy}]} directly:
    if (data?.success !== false && data?.models) {
      // (Your Lua expects data.models; your older JS parsed res.data maybe.)
      const apiModels = data.models;

      if (apiModels.length > 0 && apiModels[0].value) {
        this.default_model = apiModels[0].value;
      }

      // Add services to providers table
      this.addProviders(data.services)

      const mapping = { value: "name", title: "service", options: ["service", "privacy"] };
      const mapped = this.buildTables(apiModels, mapping);
      this.buildModelTitles(mapped);

      this.models = mapped;
      return { ...data, mappedModels: mapped, default_model: this.default_model };
    }
    // If API returns wrapped data like {data:{models:[...]}}:
    if (data?.data?.models) {
      const apiModels = data.data.models;

      if (apiModels.length > 0 && apiModels[0].value) {
        this.default_model = apiModels[0].value;
      }

      // Add services to providers table
      this.addProviders(data.data.services)

      const mapping = { value: "value", title: "title", options: ["service", "privacy", "modes"] };
      const mapped = this.buildTables(apiModels, mapping);
      this.buildModelTitles(mapped);

      // Extranct available modes
      mapped.forEach(model => {
        model.options?.modes?.forEach(mode => {
          if (!this.modes.includes(mode)) this.modes.push(mode);
        });
      });

      this.models = mapped;
      return mapped;
    }

    return data;
  }

  async getGenerationTime(images, model = '') {
    const imgs = Array.isArray(images) ? images : [];

    if (imgs.length < 1) {
      return 0;
    }

    const usedModel = model || this.selected_model || this.default_model;
    const route = 'tags/estimate';
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const headers = {
      'Authorization': `Bearer ${this.token}`,
      'Content-Type': 'application/json'
    };

    const body = {
      images: imgs.map((image) => ({
        id: image.id,
        base64_data: image.base64_data
      })),
      model: usedModel
    };

    const response = await this.sendPost(url, body, headers);

    if (!response?.success || response.status !== 200) {
      console.warn(
        '[AIinterface] Could not retrieve generation-time estimate:',
        response?.message || 'Unknown error'
      );

      return 0;
    }

    const estimates = response.data?.estimates;

    if (!Array.isArray(estimates)) {
      console.warn(
        '[AIinterface] Invalid generation-time estimate response:',
        response.data
      );

      return 0;
    }

    return estimates.reduce((total, estimate) => {
      // endpoint returns the estimated time in milliseconds
      const seconds = Number(estimate?.time) / 1000;

      return total + (Number.isFinite(seconds) && seconds > 0 ? seconds : 0);
    }, 0);
  }

  async genKeywords(e, images, options = {}) {
    if (e) e.preventDefault();

    const route = "tags/generate";
    const url = this.sanitizeUrl(`${this.host}/${route}`);

    const imgs = images || [];
    const usedModel = options.model || this.selected_model || this.default_model;

    if (!Array.isArray(imgs) || imgs.length < 1) {
      return { success: false, status: 0, message: this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_NO_IMGS_ERROR, data: null };
    }

    const apiKey = this.findAPIkey(usedModel, this.models);
    if (apiKey === false) {
      return { success: false, status: 0, message: `${this.lang.COM_JOOMGALLERY_JS_AIINT_MSG_NO_API_KEY_ERROR} '${usedModel}'`, data: null };
    }

    const headers = {
      "Authorization": `Bearer ${this.token}`,
      "Content-Type": "application/json",
    };

    const body = this.buildKeywordGenerationRequestBody(imgs, options);

    return await this.sendPost(url, body, headers);
  }
}

document.addEventListener('DOMContentLoaded', async () => {
  if (!window.Joomla) {
    throw new Error('Joomla API was not properly initialised');
  }

  // Example: pull config from Joomla options (adjust key to your code)
  const opts = Joomla.getOptions('com_joomgallery.aiinterface', {});
  const lang  = Joomla.getOptions('com_joomgallery.aiinterface.lang', {});
  const prefix = opts.prefix ?? 'jgai';
  const host = opts.host ?? 'localhost';
  const token = opts.token ?? '';
  const clientName = opts.client_name ?? 'JG-General';
  const configs = opts.configs ?? {};
  const session = opts.session ?? '';
  const baseURL = opts.base_url ?? '';
  const autoload = opts.autoload ?? false;
  let connected = false;
  let balance = 0;
  let models = {};
  let langs = {};

  window.Joomla.aiinterface = new AIinterface(prefix, host, token, clientName, configs, lang);
  let ai = window.Joomla.aiinterface;
  await ai.cleanupStaleGenerationLock();

  if(autoload) {
    // Check connction and get balance
    balance = await ai.getTokens();
    if(balance?.data?.balance) {
      connected = true;
      models = await ai.getModels();
      langs = await ai.getLanguages();

      // Update balance
      document.getElementById(prefix + '-balance-value').textContent = String(balance.data.balance);

      // Update models dropdown
      ai.addListElements('-models-dropdown', ai.models)

      // Update modes dropdown
      ai.addListElements('-modes-dropdown', ai.modes)

      // Update languages dropdown
      ai.addListElements('-langs-dropdown', ai.languages)
    } else {
      // Connection failed
      Joomla.renderMessages({warning: [ai.lang.COM_JOOMGALLERY_JS_AIINT_MSG_NO_CONNECTION_ERROR]}, );

      if(balance?.message !== 'OK') {
        Joomla.renderMessages({error: [ai.lang.COM_JOOMGALLERY_JS_AIINT_MSG_RESPOND_STATS + ': ' + balance.message]});
      }

      if(balance?.data?.messages.length > 0) {
        Joomla.renderMessages({warning: [ai.lang.COM_JOOMGALLERY_JS_AIINT_MSG_API_ANSWER + ': ' + balance.data.messages[0]]});
      }
    }
  }

  // Install event listener on geo location switch
  document.querySelectorAll('input[name="jgai_exif_location"]').forEach(el => {
    el.addEventListener('change', () => {
      const useExif = document.querySelector('input[name="jgai_exif_location"]:checked').value === '1';
      window.Joomla.aiinterface.toggleHideElement('#jgai-gr-geo-location', useExif);
    });
  });

  // Install event listeners on dropdowns
  document.querySelectorAll('[id^="'+prefix+'-"][id$="-dropdown"]').forEach(el => {
    el.querySelectorAll('.dropdown-item').forEach(item => {
      ai.addEventListenerDropdown(item);
      item.addEventListener('click', () => ai.updateSelectionSummary());
    });
  });

  // Restore generation controls only after dynamic API dropdowns are populated.
  // Use the Joomla user's language as the default; a saved choice takes precedence.
  ai.preselectUserLanguage();
  ai.restoreGenerationOptions();

  const useExifLocation = document.querySelector('input[name="jgai_exif_location"]:checked')?.value === '1';
  ai.toggleHideElement('#jgai-gr-geo-location', useExifLocation);
  ai.updateSelectionSummary();

  const taggingView = document.querySelector('.jg-tags-aiinterface');
  const tagsForm = document.getElementById('tagsForm');
  let saveOptionsQueued = false;
  const queueSaveGenerationOptions = () => {
    if (saveOptionsQueued) {
      return;
    }

    saveOptionsQueued = true;
    queueMicrotask(() => {
      ai.saveGenerationOptions();
      saveOptionsQueued = false;
    });
  };

  ['input', 'change', 'click'].forEach((eventName) => {
    taggingView?.addEventListener(eventName, (event) => {
      if (event.target instanceof Element && event.target.closest('.save-value')) {
        queueSaveGenerationOptions();
      }
    });
  });

  document.querySelectorAll('.save-value[data-save-type="keyword-list"]').forEach((element) => {
    new MutationObserver(queueSaveGenerationOptions).observe(element, {childList: true});
  });

  tagsForm?.addEventListener('submit', () => ai.saveGenerationOptions());
  ai.saveGenerationOptions();

  // Install event listeners on keyword bulk-delete controls
  document.querySelectorAll('.keyword-color-select').forEach(el => {
    el.addEventListener('click', (e) => ai.selectKeywordDeleteColor(el, e));
  });
  document.querySelectorAll('.keyword-delete-btn').forEach(el => {
    el.addEventListener('click', (e) => ai.deleteKeywordsByColor(el, e));
  });
  document.querySelectorAll('.keyword-delete-color-option').forEach(el => {
    el.addEventListener('click', (e) => ai.selectKeywordDeleteColor(el, e));
  });

  // Add the current tag-filter text as a keyword to the visible image.
  const searchInput = document.getElementById('filter_search');
  const addSearchKeywordButton = document.getElementById(`${prefix}-add-search-keyword-btn`);

  if (searchInput && addSearchKeywordButton) {
    const searchBar = searchInput.closest('.js-stools-container-bar');
    const updateAddSearchKeywordButton = () => {
      addSearchKeywordButton.disabled = searchInput.value.trim() === '';
    };

    if (searchBar) {
      searchBar.appendChild(addSearchKeywordButton);
    }

    addSearchKeywordButton.classList.remove('d-none');
    searchInput.addEventListener('input', updateAddSearchKeywordButton);
    updateAddSearchKeywordButton();
  }

  // Install event listeners on buttons
  document.querySelectorAll('[id^="'+prefix+'-"][id$="-btn"]').forEach(el => {
    const name = el.id.split('-').slice(1, -1).join('-');
    const fn = name.replace(/-([a-z])/g, (_, c) => c.toUpperCase());

    // Image Keyword Button
    let match = name.match(new RegExp(`^keyword-(\\d+)-(\\d+)$`));
    if (match) {
      const [, imgId, tagId] = match;
      el.addEventListener('click', (e) => ai.removeKeyword(el, e));
      return;
    }

    // Manual Keyword Button
    match = name.match(new RegExp(`^manual-keyword-(\\d+)$`));
    if (match) {
      el.addEventListener('click', (e) => ai.removeManualKeyword(el, e));
      return;
    }

    // Most used Keywords Button
    match = name.match(new RegExp(`^keywords-list-(\\d+)$`));
    if (match) {
      el.addEventListener('click', (e) => ai.addKeyword(el, e));
      return;
    }

    // Any other Button
    if (typeof ai[fn] === 'function') {
      el.addEventListener('click', (e) => ai[fn](el, e));
    } else {
      console.warn(`AIinterface: function ${fn}() does not exist. The corresponding button will not work.`);
    }
  });
})
