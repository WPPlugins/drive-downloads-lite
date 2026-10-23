jQuery(function ($) {
  'use strict';
  if (typeof ddll_picker === 'undefined') return;
  const i18n = ddll_picker.i18n || {};
  const t = (key, fallback) => typeof i18n[key] === 'string' && i18n[key] ? i18n[key] : fallback;
  const prefs = {multiSelect:true, content:'both', rootOnly:false, fixedName:'', openAfterInsert:false};
  const pickerLocale = ddll_picker.locale || 'en';
  const isDriveDownload = url => !!existingDriveItem(url);
  const $container = $('#woocommerce-product-data').first();
  if (!$container.length) return;
  let explorerOpening = false;
  let scanScheduled = false;
  const idle = fn => window.requestIdleCallback ? window.requestIdleCallback(fn,{timeout:500}) : setTimeout(fn,0);
  function refreshRuntimePreferences() {
    prefs.fixedName = String($('#_drivdoli_download_name').val() || ddll_picker.default_download_name || '').trim();
  }
  function pickerNotice(type, message) {
    const $target = $('#drivdoli_drive_data .ddll-product-settings-panel__content').first();
    const $parent = $target.length ? $target : $container;
    $parent.find('.ddll-explorer-notice').remove();
    $('<div/>', {class:'notice ddll-explorer-notice '+(type==='error'?'notice-error':'notice-info'), role:'alert'})
      .append($('<p/>').text(String(message||''))).prependTo($parent);
  }
  function getPickerConfig(forceRefresh) {
    return new Promise((resolve,reject)=>{
      $.ajax({url:ddll_picker.ajax_url,type:'POST',dataType:'json',timeout:15000,data:{
        action:'drivdoli_get_picker_config',nonce:ddll_picker.nonce,post_id:parseInt(ddll_picker.post_id,10)||0,force_refresh:forceRefresh?1:0
      }}).done(r=>{
        if (r && r.success && r.data && r.data.accessToken) resolve(r.data);
        else reject(new Error(typeof (r&&r.data)==='string' ? r.data : t('error_config','Google Drive is not connected or needs reauthorization.')));
      }).fail(()=>reject(new Error(t('error_connection','Could not contact WordPress.'))));
    });
  }
  function setInput($input,value) {
    if ($input && $input.length) $input.val(value).trigger('input').trigger('change');
  }

  const resourceKeyFromDoc = (doc) => {
    const key = doc && typeof doc.resourceKey === 'string' ? doc.resourceKey.trim() : '';
    return /^[A-Za-z0-9_-]+$/.test(key) ? key : '';
  };

  const appendResourceKey = (url, doc) => {
    const key = resourceKeyFromDoc(doc);
    if (!key) return url;
    try {
      const parsed = new URL(url);
      if (parsed.searchParams.get('resourcekey') === key) return url;
      parsed.searchParams.set('resourcekey', key);
      return parsed.toString();
    } catch (_) { return url; }
  };

  // Work exclusively with Google Drive API records from the built-in explorer.
  function docValue(doc, field) {
    if (!doc || typeof doc !== 'object') return '';
    return doc[field] || '';
  }

  function pickerDocumentUrl(doc) {
    const raw = String(docValue(doc, 'webViewLink') || '').trim();
    if (!raw) return '';
    try {
      const u = new URL(raw);
      if (u.protocol === 'https:' &&
          (u.hostname.toLowerCase() === 'drive.google.com' ||
           u.hostname.toLowerCase() === 'docs.google.com')) return raw;
    } catch (_) {}
    return '';
  }

  const buildFileUrlFromDoc = (doc) => {
    const id = String(docValue(doc, 'id')).trim();
    if (!/^[A-Za-z0-9_-]+$/.test(id)) return '';
    const mime = String(docValue(doc, 'mimeType'));
    const googleEditors = {
      'application/vnd.google-apps.document': 'document',
      'application/vnd.google-apps.spreadsheet': 'spreadsheets',
      'application/vnd.google-apps.presentation': 'presentation',
      'application/vnd.google-apps.drawing': 'drawings',
      'application/vnd.google-apps.form': 'forms'
    };
    const canonical = googleEditors[mime]
      ? 'https://docs.google.com/' + googleEditors[mime] + '/d/' + id + '/edit'
      : 'https://drive.google.com/file/d/' + id + '/view?usp=drive_link';
    return appendResourceKey(pickerDocumentUrl(doc) || canonical, doc);
  };

  const buildFolderUrlFromDoc = (doc) => {
    const id = String(docValue(doc, 'id')).trim();
    if (!/^[A-Za-z0-9_-]+$/.test(id)) return '';
    return appendResourceKey(pickerDocumentUrl(doc) || 'https://drive.google.com/drive/folders/' + id, doc);
  };

  const isFolderDoc = doc =>
    docValue(doc, 'mimeType') === 'application/vnd.google-apps.folder' ||
    docValue(doc, 'type') === 'folder';


  // The explorer may preselect only the item already attached to this download row.
  // Never interpret a link to another service as a Google Drive file ID.
  function existingDriveItem(url) {
    try {
      const parsed = new URL(String(url || '').trim());
      if (parsed.protocol !== 'https:' ||
          !['drive.google.com', 'docs.google.com'].includes(parsed.hostname.toLowerCase())) return null;
      const match = parsed.pathname.match(/\/(?:folders|(?:file|document|spreadsheets|presentation|forms|drawings)\/d)\/([A-Za-z0-9_-]+)(?:\/|$)/);
      const id = match ? match[1] : parsed.searchParams.get('id');
      if (!id || !/^[A-Za-z0-9_-]{2,}$/.test(id)) return null;
      const resourceKey = parsed.searchParams.get('resourcekey') || '';
      return {id, resourceKey:/^[A-Za-z0-9_-]+$/.test(resourceKey) ? resourceKey : ''};
    } catch (_) { return null; }
  }

  const DOWNLOAD_NAME_INPUTS = [
    'input[name*="_wc_file_names"]',
    'input[name*="variable_files"][name$="[name]"]',
    'input[name^="_wc_variation_file_names["]'
  ].join(', ');

  const DOWNLOAD_URL_INPUTS = [
    'input[name*="_wc_file_urls"]',
    'input[name*="variable_files"][name$="[file]"]',
    'input[name*="variable_files"][name$="[url]"]',
    'input[name^="_wc_variation_file_urls["]'
  ].join(', ');

  const DOWNLOAD_ROW_CONTAINERS = [
    'tr',
    '.wc-download-row',
    '.downloadable_file',
    '.woocommerce_downloadable_file',
    '.wc-metabox'
  ].join(', ');

  function inputsWithin($context, selector) {
    if (!$context || !$context.length) return $();
    return $context.find(selector).add($context.filter(selector));
  }

  function getDownloadBox($context) {
    if (!$context || !$context.length) return $();

    const $direct = $context.closest('.downloadable_files').first();
    if ($direct.length) return $direct;

    const $inside = $context.find('.downloadable_files').first();
    return $inside.length ? $inside : $();
  }

  function notifyWooCommerceDownloadChange($downloadBox) {
    const $variation = $downloadBox.closest('.woocommerce_variation');

    if ($variation.length) {
      $variation.addClass('variation-needs-update');
      $('button.cancel-variation-changes, button.save-variation-changes').prop('disabled', false);
      $(document.body).trigger('woocommerce_variations_input_changed');
    }

    $('#woocommerce-product-data').trigger('woocommerce-product-type-change');
  }

  function removeDownloadRow($row) {
    if (!$row || !$row.length) return false;

    const $downloadBox = getDownloadBox($row);
    $row.remove();

    if ($downloadBox.length) {
      notifyWooCommerceDownloadChange($downloadBox);
    }

    scheduleScan();
    return true;
  }

  // Read only the download rows in this product (or this variation). The
  // Google Drive ID identifies an existing linked item; the WooCommerce label
  // remains a separate, administrator-editable value.
  function savedDriveDownloads($context) {
    const $box = getDownloadBox($context);
    const items = [];
    const rowsById = new Map();
    if (!$box.length) return {items, rowsById};
    $box.find('tbody tr').each(function () {
      const $row = $(this);
      const url = String(inputsWithin($row, DOWNLOAD_URL_INPUTS).first().val() || '').trim();
      const parsed = existingDriveItem(url);
      if (!parsed) return;
      if (!rowsById.has(parsed.id)) rowsById.set(parsed.id, []);
      rowsById.get(parsed.id).push($row);
      if (items.some(file => file.id === parsed.id)) return;
      const isFolder = /\/folders\//.test(url);
      items.push({id:parsed.id,resourceKey:parsed.resourceKey,
        mimeType:isFolder ? 'application/vnd.google-apps.folder' : 'application/octet-stream',
        name:parsed.id,webViewLink:url});
    });
    return {items, rowsById};
  }

  // Look up original Drive names before the explorer becomes visible. Never
  // confuse a WooCommerce label such as "Download" with a file's actual name.
  async function resolveSavedNames(items, token) {
    let cursor = 0;
    const fetchOne = async file => {
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), 4000);
      try {
        const url = new URL('https://www.googleapis.com/drive/v3/files/' + encodeURIComponent(file.id));
        url.searchParams.set('fields','id,name,mimeType,resourceKey,webViewLink');
        url.searchParams.set('supportsAllDrives','true');
        const headers = {'Authorization':'Bearer ' + token};
        if (file.resourceKey) headers['X-Goog-Drive-Resource-Keys'] = file.id + '/' + file.resourceKey;
        const response = await window.fetch(url.href,{headers,credentials:'omit',cache:'no-store',signal:controller.signal});
        if (!response.ok) return;
        const data = await response.json();
        if (data && data.id === file.id) {
          if (typeof data.name === 'string' && data.name.trim()) file.name = data.name.trim();
          if (typeof data.mimeType === 'string') file.mimeType = data.mimeType;
          if (typeof data.webViewLink === 'string' && data.webViewLink) file.webViewLink = data.webViewLink;
        }
      } catch (_) { /* An inaccessible old link must not prevent editing. */ }
      finally {clearTimeout(timer);}
    };
    async function worker() {while (cursor < items.length) await fetchOne(items[cursor++]);}
    await Promise.all(Array.from({length:Math.min(3,items.length)},()=>worker()));
  }

  function uniqueDownloadKey() {
    return 'wcgdf_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
  }

  function reindexClonedDownloadRow($row) {
    const key = uniqueDownloadKey();

    $row.find('[name]').each(function () {
      const $field = $(this);
      let name = String($field.attr('name') || '');

      name = name.replace(/(_wc_file_(?:names|urls)\[)[^\]]+(\])/, '$1' + key + '$2');
      name = name.replace(/(_wc_variation_file_(?:names|urls)\[[^\]]+\]\[)[^\]]+(\])/, '$1' + key + '$2');
      name = name.replace(/(variable_files\[[^\]]+\]\[)[^\]]+(\]\[(?:name|file|url)\])/, '$1' + key + '$2');

      if (name) $field.attr('name', name);
    });

    return $row;
  }

  function cleanClonedDownloadRow($row) {
    if (!$row || !$row.length) return $();

    $row.find('.wcgdf-select-folder').remove();

    $row.find('.wcgdf-download-actions').each(function () {
      const $actions = $(this);
      const $upload = $actions.find('.upload_file_button').first().detach();

      if ($upload.length) {
        $upload.prop('hidden', false).show().removeAttr('aria-hidden tabindex');
        $actions.replaceWith($upload);
      } else {
        $actions.remove();
      }
    });

    $row
      .removeClass('wcgdf-picker-summary-wrap')
      .find('.wcgdf-picker-btn-wrap')
      .removeClass('wcgdf-picker-btn-wrap');

    $row.find('.wcgdf-delete-cell').removeClass('wcgdf-delete-cell');
    $row.find('.disabled').remove();
    $row.find('[id]').removeAttr('id');
    $row.find('[aria-describedby]').removeAttr('aria-describedby');

    $row.find('input, textarea').each(function () {
      const $field = $(this);

      if ($field.is(':checkbox, :radio')) {
        $field.prop('checked', false).removeAttr('checked');
      } else {
        $field.val('').attr('value', '');
      }
    });

    $row.find('select').each(function () {
      this.selectedIndex = 0;
    });

    $row.find('.upload_file_button').removeData('drivdoli-bound').prop('hidden', false).show().removeAttr('aria-hidden tabindex');
    return $row;
  }

  function appendClonedDownloadRow($context, $downloadBox) {
    let $sourceRow = $context && $context.length ? $context.closest('tr').first() : $();
    if (!$sourceRow.length || !inputsWithin($sourceRow, DOWNLOAD_URL_INPUTS).length) {
      $sourceRow = $downloadBox.find('tbody tr').filter(function () {
        return inputsWithin($(this), DOWNLOAD_URL_INPUTS).length > 0;
      }).first();
    }
    if (!$sourceRow.length) return $();

    const $tbody = $sourceRow.closest('tbody');
    if (!$tbody.length || !$tbody.closest($downloadBox).length) return $();

    const $row = reindexClonedDownloadRow(cleanClonedDownloadRow($sourceRow.clone(false, false)));
    if (!$row.length || !inputsWithin($row, DOWNLOAD_URL_INPUTS).length) return $();

    $tbody.append($row);
    return $row;
  }

  function appendNativeDownloadRow($context, $downloadBox) {
    const $table = ($context && $context.length ? $context.closest('table.widefat') : $()).first();
    const $targetTable = $table.length ? $table : $downloadBox.find('table.widefat').first();
    const $tbody = $targetTable.children('tbody').first();
    const $add = $targetTable.find('tfoot .button.insert[data-row], tfoot .add_downloadable_file').first();

    if (!$tbody.length || !$add.length) return $();

    const before = $tbody.children('tr').length;
    $add.trigger('click');

    const $rows = $tbody.children('tr');
    return $rows.length > before ? $rows.last() : $();
  }

  function createDownloadRow($context) {
    const $downloadBox = getDownloadBox($context);
    if (!$downloadBox.length) return $();

    let $row = appendNativeDownloadRow($context, $downloadBox);

    if (!$row.length) {
      $row = appendClonedDownloadRow($context, $downloadBox);
    }

    if (!$row.length) return $();

    const $upload = $row.find('.upload_file_button').first();
    if ($upload.length) ensureButtonForUpload($upload);

    notifyWooCommerceDownloadChange($downloadBox);
    return $row;
  }

  async function placeUrlInDownloads(url, $context, nameOverride, forceNew, transaction) {
    const fixedName = (nameOverride || prefs.fixedName || t('default_download_name', 'Download')).trim();
    let $ctx = $context && $context.length ? $context : $(document);
    const $variation = $ctx.closest('.woocommerce_variation');
    const $downloadBox = getDownloadBox($ctx);
    const $scope = $downloadBox.length
      ? $downloadBox
      : ($variation.length ? $variation : $('#woocommerce-product-data'));
    let $createdRow = $();

    if (forceNew) {
      const $newRow = createDownloadRow($ctx);
      if ($newRow.length) {
        $ctx = $newRow;
        $createdRow = $newRow;
        if (transaction) transaction.createdRows.push($newRow[0]);
      } else {
        if (transaction) transaction.error = t('error_add_download_row', 'WooCommerce could not create another download row. Save the product and try again.');
        else pickerNotice('error', t('error_add_download_row', 'WooCommerce could not create another download row. Save the product and try again.'));
        return false;
      }
    }

    let $row = $ctx.closest(DOWNLOAD_ROW_CONTAINERS).first();
    if (!$row.length) $row = $ctx;

    let $nameInputs = inputsWithin($row, DOWNLOAD_NAME_INPUTS);
    let $urlInputs = inputsWithin($row, DOWNLOAD_URL_INPUTS);

    if (!$urlInputs.length && !forceNew) {
      const $emptyUrl = $scope.find(DOWNLOAD_URL_INPUTS).filter(function () {
        return String($(this).val() || '').trim() === '';
      }).first();

      if ($emptyUrl.length) {
        $row = $emptyUrl.closest(DOWNLOAD_ROW_CONTAINERS).first();
        if (!$row.length) $row = $emptyUrl.parent();
        $nameInputs = inputsWithin($row, DOWNLOAD_NAME_INPUTS);
        $urlInputs = inputsWithin($row, DOWNLOAD_URL_INPUTS);
      }
    }

    if ($urlInputs.length) {
      if (transaction) {
        [$nameInputs.first(), $urlInputs.first()].forEach($field => {
          if ($field.length && !transaction.before.has($field[0])) transaction.before.set($field[0], $field.val());
        });
      }
      // Reconfirming an already-linked Drive item must preserve its custom name.
      const oldUrl = String($urlInputs.first().val() || '');
      const oldItem = existingDriveItem(oldUrl);
      const newItem = existingDriveItem(url);
      const sameDownload = oldUrl === url || (oldItem && newItem && oldItem.id === newItem.id);
      if (!sameDownload && $nameInputs.length) setInput($nameInputs.first(), fixedName);
      if (oldUrl !== url) setInput($urlInputs.first(), url);
      return true;
    }

    if ($createdRow.length) {
      removeDownloadRow($createdRow);
    }

    if (transaction) transaction.error = t('error_download_fields_not_found', 'The WooCommerce download fields could not be found. Save the product and try again.');
    else pickerNotice('error', t('error_download_fields_not_found', 'The WooCommerce download fields could not be found. Save the product and try again.'));
    return false;
  }

  function nextDownloadName(base, $context) {
    const $box = getDownloadBox($context);
    if (!$box.length) return base;
    const escaped = base.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
    const numbered = new RegExp('^' + escaped + ' \\(([1-9][0-9]*)\\)$');
    let highest = 0;
    inputsWithin($box, DOWNLOAD_NAME_INPUTS).each(function () {
      const existing = String($(this).val() || '').trim();
      if (existing === base) highest = Math.max(highest, 1);
      else {
        const match = existing.match(numbered);
        if (match && Number.isSafeInteger(Number(match[1]))) highest = Math.max(highest, Number(match[1]));
      }
    });
    return highest ? base + ' (' + (highest + 1) + ')' : base;
  }

  async function placeMultiple(docs, $context, appendFirst, firstName) {
    const list = Array.isArray(docs) ? docs : [];
    const transaction = {before:new Map(), createdRows:[], error:''};
    const openedUrls = [];
    let inserted = 0;
    try {
      for (const doc of list) {
        const base = String(prefs.fixedName || '').trim();
        const driveName = typeof doc.name === 'string' ? doc.name.replace(/[\r\n\t\0]+/g, ' ').trim() : '';
        const fallbackId = typeof doc.id === 'string' ? doc.id.trim() : '';
        const name = inserted === 0 && firstName
          ? firstName
          : (base ? nextDownloadName(base, $context) : (driveName || fallbackId));
        const url = isFolderDoc(doc) ? buildFolderUrlFromDoc(doc) : buildFileUrlFromDoc(doc);
        if (!url) throw new Error(t('error_validate_folder', 'Error validating folder.'));
        const placed = await placeUrlInDownloads(url, $context, name, !!appendFirst || inserted > 0, transaction);
        if (!placed) throw new Error(transaction.error || t('error_add_download_row', 'WooCommerce could not create another download row.'));
        openedUrls.push(url);
        inserted++;
      }
      if (prefs.openAfterInsert) openedUrls.forEach(url => {
        try { window.open(url, '_blank', 'noopener,noreferrer'); } catch (_) { /* Popup may be blocked. */ }
      });
      return inserted;
    } catch (error) {
      transaction.createdRows.slice().reverse().forEach(row => {
        if (row && row.isConnected) removeDownloadRow($(row));
      });
      transaction.before.forEach((value, input) => {
        if (input && input.isConnected) setInput($(input), value);
      });
      refreshRowButtons($container);
      throw error;
    }
  }

  function rowButtonLabel($button) {
    if ($button.hasClass('wcgdf-add-drive')) return t('btn_add_google_drive', 'Add Google Drive');
    const $row = $button.closest(DOWNLOAD_ROW_CONTAINERS).first();
    return isDriveDownload(inputsWithin($row, DOWNLOAD_URL_INPUTS).first().val())
      ? t('btn_change_google_drive', 'Change Google Drive')
      : t('btn_google_drive', 'Google Drive');
  }

  function refreshRowButtons($scope) {
    ($scope && $scope.length ? $scope : $container)
      .find('.wcgdf-select-folder-inline').each(function () {
        const $button = $(this);
        const $row = $button.closest(DOWNLOAD_ROW_CONTAINERS).first();
        const $native = $row.find('.upload_file_button').first();
        if (!$native.length) return;
        const drive = isDriveDownload(inputsWithin($row, DOWNLOAD_URL_INPUTS).first().val());
        if (!$button.is('[aria-busy="true"]')) $button.text(rowButtonLabel($button));
        $native.prop('hidden', drive).toggle(!drive);
        $button.prop('hidden', !drive).toggle(drive);
        if (drive) {
          $native.attr({'aria-hidden':'true',tabindex:'-1'});
          $button.removeAttr('aria-hidden tabindex');
        } else {
          $native.removeAttr('aria-hidden tabindex');
          $button.attr({'aria-hidden':'true',tabindex:'-1'});
        }
      });
  }

  function ensureButtonForUpload($uploadBtn) {
    if (!$uploadBtn || !$uploadBtn.length || !$uploadBtn.closest('.downloadable_files').length) return;
    if ($uploadBtn.data('drivdoli-bound')) return;

    const $rowTable = $uploadBtn.closest('tr');
    const $rowLike = $uploadBtn.closest('.wc-download-row, .wc-metabox');
    const $btn = $('<button type="button" class="button wcgdf-select-folder wcgdf-select-folder-inline"></button>')
      .text(t('btn_google_drive', 'Google Drive'))
      .on('click.ddllPicker', openPicker);

    if ($rowTable.length) {
      $rowTable.addClass('wcgdf-picker-summary-wrap');
      $rowTable.closest('table').addClass('wcgdf-mobile-downloads');
      $rowTable.children('td.file_name').attr('data-wcgdf-mobile-label', t('placeholder_name', 'File name'));
      $rowTable.children('td.file_url').attr('data-wcgdf-mobile-label', t('placeholder_url', 'File URL'));
      const $cell = $uploadBtn.closest('td, .file_url_choose');
      if ($cell.length) {
        $cell.addClass('wcgdf-picker-btn-wrap file_url_choose');
        let $actions = $cell.children('.wcgdf-download-actions').first();
        if (!$actions.length) {
          $actions = $('<span class="wcgdf-download-actions"></span>');
          $uploadBtn.before($actions);
        }
        $actions.append($btn, $uploadBtn);
      } else {
        $uploadBtn.before($btn);
      }
      const $delete = $rowTable.find('a.delete').first();
      if ($delete.length) {
        $delete.closest('td').addClass('wcgdf-delete-cell');
        $delete.attr({'aria-label': t('remove', 'Remove'), title: t('remove', 'Remove')});
      }
    } else {
      if ($rowLike.length) $rowLike.addClass('wcgdf-picker-summary-wrap');
      $uploadBtn.before($btn);
    }
    $uploadBtn.data('drivdoli-bound', true);
    refreshRowButtons($rowTable.length ? $rowTable : $rowLike);
  }

  // Keep WooCommerce's original Add File handler; add a separate Drive action.
  function ensureAddDriveButtons() {
    $container.find('.downloadable_files table.widefat').each(function () {
      const $table = $(this);
      const $add = $table.find('tfoot .button.insert[data-row], tfoot .add_downloadable_file').first();
      if (!$add.length) return;
      let $actions = $add.closest('.wcgdf-add-actions');
      if (!$actions.length) {
        $actions = $('<span class="wcgdf-add-actions"></span>');
        $add.before($actions);
        $actions.append($add);
      }
      $add.prop('hidden', false).show().removeAttr('aria-hidden tabindex');
      if ($actions.children('.wcgdf-add-drive').length) return;
      $('<button type="button" class="button wcgdf-add-drive"></button>')
        .text(t('btn_add_google_drive', 'Add Google Drive'))
        .on('click.ddllPicker', openPicker)
        .prependTo($actions);
    });
  }

  function scanAndInject() {
    $container.find('.downloadable_files .upload_file_button').each(function () {
      ensureButtonForUpload($(this));
    });
    ensureAddDriveButtons();
    refreshRowButtons($container);
  }

  function scheduleScan() {
    if (scanScheduled) return;
    scanScheduled = true;
    idle(() => {
      try { scanAndInject(); }
      finally { scanScheduled = false; }
    });
  }

  scheduleScan();
  const mo = new MutationObserver(muts => {
    for (const m of muts) {
      if (!m.addedNodes || !m.addedNodes.length) continue;
      for (const node of m.addedNodes) {
        if (!(node instanceof HTMLElement)) continue;
        if ((node.matches && node.matches('.downloadable_files, .woocommerce_downloadable_files, .wc-download-row, .wc-metabox, .upload_file_button')) ||
            (node.querySelector && node.querySelector('.upload_file_button, .downloadable_files'))) {
          scheduleScan();
          return;
        }
      }
    }
  });
  mo.observe($container[0], {childList:true, subtree:true});

  // Changing a URL from a native file to Drive (or back) updates the sole row action.
  $(document).on('input change', DOWNLOAD_URL_INPUTS.split(', ').map(selector => '#woocommerce-product-data ' + selector).join(', '), function () {
    refreshRowButtons($(this).closest(DOWNLOAD_ROW_CONTAINERS));
  });
  $(document).on('change', '#_downloadable, select#product-type', scheduleScan);
  $(document).on('woocommerce_variations_loaded woocommerce_variations_added', scheduleScan);
  $(document).on('click', '#woocommerce-product-data .add_downloadable_file, #woocommerce-product-data .upload_file_button', scheduleScan);


  async function openPicker(e) {
    e.preventDefault();e.stopPropagation();
    if (explorerOpening) return;
    explorerOpening=true;
    const $btn=$(this);
    $btn.attr('aria-busy','true').text(t('btn_loading','Loading...'));
    const isAddAction = $btn.hasClass('wcgdf-add-drive');
    const $row = isAddAction ? $() : $btn.closest(DOWNLOAD_ROW_CONTAINERS).first();
    const $scope = $btn.closest('.downloadable_files,.woocommerce_variation,.woocommerce_options_panel,#woocommerce-product-data');
    let released=false;
    function release(){if(released)return;released=true;explorerOpening=false;$btn.removeAttr('aria-busy').text(rowButtonLabel($btn));}
    try {
      refreshRuntimePreferences();
      // Both actions display the files already attached to this specific
      // product/variation. Add appends; Change replaces the clicked row.
      const existingSelection = existingDriveItem(inputsWithin($row, DOWNLOAD_URL_INPUTS).first().val());
      const saved = savedDriveDownloads($row.length ? $row : $scope);
      const savedIds = new Set(saved.items.map(file => file.id));
      const cfg = await getPickerConfig();
      await resolveSavedNames(saved.items, cfg.accessToken);
      if (!window.WCGDFDriveExplorer || typeof window.WCGDFDriveExplorer.open !== 'function') throw new Error(t('error_picker','The Drive explorer is unavailable.'));
      await window.WCGDFDriveExplorer.open({
        accessToken:cfg.accessToken,
        existingSelection:isAddAction ? null : existingSelection,
        existingSelections:saved.items,
        replaceId:!isAddAction && existingSelection ? existingSelection.id : '',
        rootId:cfg.rootId || '',
        refreshAccessToken:()=>getPickerConfig(true),
        supportsAllDrives:false,
        canUpload:cfg.canUpload===true,
        canManage:false,
        locale:pickerLocale,
        prefs:Object.assign({},prefs),
        onClose:release,
        onSelect:async (docs, removedIds)=>{
          if (!Array.isArray(docs)) return;
          const selectedIds = new Set(docs.map(doc => doc.id));
          const newDocs = docs.filter(doc => !savedIds.has(doc.id));
          const removed = (Array.isArray(removedIds) ? removedIds : [])
            .filter(id => savedIds.has(id) && !selectedIds.has(id));
          if (!newDocs.length && !removed.length) return;
          for (const doc of newDocs) {
            if (!(isFolderDoc(doc)?buildFolderUrlFromDoc(doc):buildFileUrlFromDoc(doc)))
              throw new Error(t('error_invalid_drive_file', 'Invalid Google Drive file or folder.'));
          }
          const $check=$('#_downloadable').first();
          const originallyDownloadable=!$check.length || $check.is(':checked');
          if (newDocs.length && !originallyDownloadable) $check.prop('checked',true).trigger('change');
          try {
            const replacing = !isAddAction && $row.length && existingSelection &&
              removed.includes(existingSelection.id) && newDocs.length > 0;
            if (newDocs.length) {
              const $target=$row.length?$row:$scope;
              const oldLabel=replacing ? String(inputsWithin($row,DOWNLOAD_NAME_INPUTS).first().val()||'').trim() : '';
              const rowOccupied=isAddAction || !replacing;
              const n=await placeMultiple(newDocs,$target,rowOccupied,oldLabel);
              if (n!==newDocs.length) throw new Error(t('error_add_downloads', 'WooCommerce could not add all downloads.'));
            }
            // Remove only explicitly deselected WooCommerce rows. Never delete
            // any files from Google Drive or unrelated WooCommerce downloads.
            for (const id of removed) {
              if (replacing && id === existingSelection.id) continue;
              (saved.rowsById.get(id)||[]).forEach(row=>removeDownloadRow(row));
            }
          } catch(err) {
            if (!originallyDownloadable && $check.length) $check.prop('checked',false).trigger('change');
            throw err;
          }
        }
      });
    } catch(err){release();pickerNotice('error',String(err && err.message || err));}
  }
});
