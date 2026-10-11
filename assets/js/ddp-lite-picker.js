jQuery(function ($) {
  'use strict';

  if (typeof ddll_picker === 'undefined') {
    return;
  }

  const i18n = ddll_picker.i18n || {};
  const t = (key, fallback) =>
    typeof i18n[key] === 'string' && i18n[key].length ? i18n[key] : fallback;

  let pickerReady = false;
  let pickerLoading = false;
  let pickerOpen = false;

  function loadGoogleApi() {
    if (pickerReady) {
      return Promise.resolve();
    }

    if (pickerLoading) {
      return new Promise((resolve, reject) => {
        const start = Date.now();
        const tId = setInterval(() => {
          if (pickerReady) {
            clearInterval(tId);
            resolve();
          } else if (Date.now() - start > 15000) {
            clearInterval(tId);
            pickerLoading = false;
            reject(t('error_gapi_load', 'Could not load the Google API.'));
          }
        }, 50);
      });
    }

    pickerLoading = true;

    return new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = 'https://apis.google.com/js/api.js';
      s.async = true;
      s.onload = () => {
        if (window.gapi && window.gapi.load) {
          window.gapi.load('client:picker', () => {
            pickerReady = true;
            pickerLoading = false;
            resolve();
          });
        } else {
          pickerLoading = false;
          reject(t('error_gapi_load', 'Could not load the Google API.'));
        }
      };
      s.onerror = () => {
        pickerLoading = false;
        reject(t('error_gapi_load', 'Could not load the Google API.'));
      };
      document.head.appendChild(s);
    });
  }

  function getPickerConfig() {
    return new Promise((resolve, reject) => {
      if (!ddll_picker.ajax_url || !ddll_picker.nonce) {
        reject(t('error_config', 'Configuration error'));
        return;
      }

      $.ajax({
        url: ddll_picker.ajax_url,
        type: 'POST',
        dataType: 'json',
        data: {
          action: 'drivdoli_get_picker_config',
          nonce: ddll_picker.nonce,
          post_id: Number.parseInt(ddll_picker.post_id, 10) || 0
        },
        timeout: 15000
      })
        .done((r) => {
          if (r && r.success && r.data) {
            resolve(r.data);
          } else {
            reject((r && r.data) || t('error_config', 'Configuration error'));
          }
        })
        .fail(() => reject(t('error_connection', 'Connection error.')));
    });
  }

  function resourceKeyFromDoc(doc) {
    const key = doc && typeof doc.resourceKey === 'string' ? doc.resourceKey.trim() : '';
    return /^[A-Za-z0-9_-]+$/.test(key) ? key : '';
  }

  function appendResourceKey(url, doc) {
    const key = resourceKeyFromDoc(doc);
    if (!key) {
      return url;
    }
    return url + (url.includes('?') ? '&' : '?') + 'resourcekey=' + encodeURIComponent(key);
  }

  function pickerDocumentUrl(doc) {
    // Picker supplies the appropriate URLs for Docs, Sheets and Slides.
    // Only accept Google-owned HTTPS hosts; never insert an arbitrary URL.
    const raw = String(doc[google.picker.Document.URL] || '').trim();
    if (!raw) return '';
    try {
      const parsed = new URL(raw);
      const host = parsed.hostname.toLowerCase();
      if (parsed.protocol === 'https:' &&
          (host === 'drive.google.com' || host === 'docs.google.com')) {
        return raw;
      }
    } catch (e) {
      // Use the canonical Google URL below instead.
    }
    return '';
  }

  function buildFileUrl(doc) {
    const id = String(doc[google.picker.Document.ID] || '').trim();
    if (!/^[A-Za-z0-9_-]+$/.test(id)) return '';
    const mime = String(doc[google.picker.Document.MIME_TYPE] || '');
    const editors = {
      'application/vnd.google-apps.document': 'document',
      'application/vnd.google-apps.spreadsheet': 'spreadsheets',
      'application/vnd.google-apps.presentation': 'presentation',
      'application/vnd.google-apps.drawing': 'drawings',
      'application/vnd.google-apps.form': 'forms'
    };
    const fallback = editors[mime]
      ? 'https://docs.google.com/' + editors[mime] + '/d/' + id + '/edit'
      : 'https://drive.google.com/file/d/' + id + '/view?usp=drive_link';
    return appendResourceKey(pickerDocumentUrl(doc) || fallback, doc);
  }

  function buildFolderUrl(doc) {
    const id = String(doc[google.picker.Document.ID] || '').trim();
    if (!/^[A-Za-z0-9_-]+$/.test(id)) return '';
    return appendResourceKey(
      pickerDocumentUrl(doc) || 'https://drive.google.com/drive/folders/' + id,
      doc
    );
  }

  function isFolderDoc(doc) {
    const mt = doc[google.picker.Document.MIME_TYPE];
    const typ = doc[google.picker.Document.TYPE];
    return mt === 'application/vnd.google-apps.folder' || typ === 'folder';
  }

  function setInput($input, value) {
    if ($input && $input.length) {
      $input.val(value).trigger('input').trigger('change');
    }
  }

  function currentDownloadName() {
    const value = String($('#_drivdoli_download_name').val() || '').trim();
    if (value) {
      return value;
    }
    return String(ddll_picker.default_download_name || 'Download').trim() || 'Download';
  }

  function placeUrlInDownloads(url, $context, nameOverride) {
    const baseName =
      (nameOverride || ddll_picker.default_download_name || 'Download').trim();

    const $ctx = $context && $context.length ? $context : $(document);

    const $variation = $ctx.closest('.woocommerce_variation');
    if ($variation.length) {
      let $rowVar = $ctx.closest('tr, .wc-download-row');
      if (!$rowVar.length) {
        $rowVar = $variation;
      }

      const $nameInputsVar = $rowVar.find(
        'input[name*="variable_files"][name$="[name]"], ' +
          'input[name^="_wc_variation_file_names["]'
      );
      const $urlInputsVar = $rowVar.find(
        'input[name*="variable_files"][name$="[file]"], ' +
          'input[name*="variable_files"][name$="[url]"], ' +
          'input[name^="_wc_variation_file_urls["]'
      );

      if ($urlInputsVar.length) {
        if ($nameInputsVar.length) {
          setInput($nameInputsVar.first(), baseName);
        }
        if ($urlInputsVar.length) {
          setInput($urlInputsVar.first(), url);
        }
        return true;
      }
    }

    const $nameInputsCtx = $ctx.find('input[name*="_wc_file_names"]');
    const $urlInputsCtx = $ctx.find('input[name*="_wc_file_urls"]');

    if ($urlInputsCtx.length) {
      if ($nameInputsCtx.length) {
        setInput($nameInputsCtx.first(), baseName);
      }
      if ($urlInputsCtx.length) {
        setInput($urlInputsCtx.first(), url);
      }
      return true;
    }

    const $tables = $ctx.find(
      '.woocommerce_downloadable_files, .wc-product-downloads, .wc-downloads'
    );
    if ($tables.length) {
      const $tbody = $tables.first().find('tbody');
      if ($tbody.length) {
        const index = $tbody.find('tr').length;

        const esc = (s) =>
          String(s).replace(/[&<>"']/g, (c) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
          }[c]));

        const escName = esc(baseName);
        const escUrl = esc(url);
        const phName = esc(t('placeholder_name', 'File name'));
        const phUrl = esc(t('placeholder_url', 'File URL'));
        const choose = esc(t('choose_file', 'Choose file'));
        const update = esc(t('insert_url', 'Insert URL'));
        const delTxt = esc(t('remove', 'Remove'));

        $tbody.append(
          '<tr>' +
            '<td class="sort"></td>' +
            '<td><input type="text" class="input_text" name="_wc_file_names[' +
            index +
            ']" value="' +
            escName +
            '" placeholder="' +
            phName +
            '" /></td>' +
            '<td><input type="text" class="input_text" name="_wc_file_urls[' +
            index +
            ']" value="' +
            escUrl +
            '" placeholder="' +
            phUrl +
            '" /></td>' +
            '<td class="file_url_choose" width="1%"><a href="#" class="button upload_file_button" data-choose="' +
            choose +
            '" data-update="' +
            update +
            '">' +
            choose +
            '</a></td>' +
            '<td width="1%"><a href="#" class="delete">' +
            delTxt +
            '</a></td>' +
          '</tr>'
        );
        return true;
      }
    }

    const $n = $container.find('input[name*="_wc_file_names"]').last();
    const $u = $container.find('input[name*="_wc_file_urls"]').last();

    if ($u.length) {
      if ($n.length) {
        setInput($n, baseName);
      }
      if ($u.length) {
        setInput($u, url);
      }
      return true;
    }

    const msgCopied = t(
      'alert_url_copied',
      'URL copied. Paste it into "File URL".'
    );
    const msgPrompt = t('prompt_copy_url', 'Copy this URL:');

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(
        () => {
          alert(msgCopied);
        },
        () => {
          window.prompt(msgPrompt, url);
        }
      );
    } else {
      window.prompt(msgPrompt, url);
    }

    return false;
  }

  const $container = $('#woocommerce-product-data').first();
  if (!$container.length) {
    return;
  }

  let scanScheduled = false;

  function idle(fn) {
    return window.requestIdleCallback
      ? window.requestIdleCallback(fn, { timeout: 500 })
      : setTimeout(fn, 0);
  }

  function ensureButtonForUpload($uploadBtn) {
    if (!$uploadBtn || !$uploadBtn.length) {
      return;
    }

    if ($uploadBtn.data('drivdoli-bound')) {
      return;
    }

    const label = t('btn_choose', 'Choose from Google Drive');

    const $rowTable = $uploadBtn.closest('tr');
    const $rowLike = $uploadBtn.closest('.wc-download-row, .wc-metabox');

    const $btn = $('<button type="button" class="button wcgdf-select-folder wcgdf-select-folder-inline"></button>').text(label);
    // Bind at the button itself so WooCommerce metabox click handlers do not
    // receive this click and toggle or scroll the product editor.
    $btn.on('click.ddllPicker', openPicker);

    if ($rowTable.length) {
      $rowTable.addClass('wcgdf-picker-summary-wrap');
      const $targetCell = $uploadBtn.closest('td, .file_url_choose');

      if ($targetCell.length) {
        $targetCell.addClass('wcgdf-picker-btn-wrap file_url_choose');

        let $actions = $targetCell.children('.wcgdf-download-actions').first();
        if (!$actions.length) {
          $actions = $('<span class="wcgdf-download-actions"></span>');
          $uploadBtn.before($actions);
          $actions.append($uploadBtn.detach());
        }

        $actions.prepend($btn);
      } else {
        $uploadBtn.before($btn);
      }

      const $deleteCell = $rowTable.find('a.delete').first().closest('td');
      if ($deleteCell.length) {
        $deleteCell.addClass('wcgdf-delete-cell');
      }
    } else if ($rowLike.length) {
      $rowLike.addClass('wcgdf-picker-summary-wrap');
      $uploadBtn.before($btn);
    } else {
      $uploadBtn.before($btn);
    }

    $uploadBtn.data('drivdoli-bound', true);
  }

  function scanAndInject(target) {
    const $ctx = target ? $(target) : $container;
    $ctx.find('.upload_file_button').each(function () {
      ensureButtonForUpload($(this));
    });
  }

  function scheduleScan(target) {
    if (scanScheduled) return;
    scanScheduled = true;
    idle(() => {
      scanAndInject(target);
      scanScheduled = false;
    });
  }

  scheduleScan($container);

  if ($container.length) {
    const mo = new MutationObserver((muts) => {
      for (const m of muts) {
        if (m.addedNodes && m.addedNodes.length) {
          for (const n of m.addedNodes) {
            if (!(n instanceof HTMLElement)) continue;

            if (
              (n.matches &&
                n.matches(
                  '.woocommerce_downloadable_files, .wc-product-downloads, .wc-downloads, .wc-download-row, .wc-metabox'
                )) ||
              (n.querySelector && n.querySelector('.upload_file_button'))
            ) {
              scheduleScan(n);
            }
          }
        }
      }
    });
    mo.observe($container[0], { childList: true, subtree: true });
  }

  $(document).on('change', '#_downloadable, select#product-type', () =>
    scheduleScan($container)
  );

  $(document).on(
    'woocommerce_variations_loaded woocommerce_variations_added',
    () => scheduleScan($container)
  );

  $(document).on(
    'click',
    '.add_downloadable_file, .upload_file_button',
    () => scheduleScan($container)
  );

  // Remember the viewport before Google creates its modal/iframe. Some
  // WordPress editor layouts react to focus and third-party popup insertion.
  // Restoring during the opening frames prevents a jump without locking the
  // background page or changing how Google Picker itself handles scrolling.
  function captureEditorScroll($trigger) {
    const nested = [];
    $trigger.parents().each(function () {
      if (this === document.body || this === document.documentElement) return;
      if (this.scrollHeight > this.clientHeight + 2 &&
          (this.scrollTop !== 0 || this.scrollLeft !== 0)) {
        nested.push({ node: this, top: this.scrollTop, left: this.scrollLeft });
      }
    });
    return { x: window.scrollX, y: window.scrollY, nested };
  }

  function restoreEditorScroll(position) {
    if (!position) return;
    position.nested.forEach(({ node, top, left }) => {
      if (node.isConnected && (node.scrollTop !== top || node.scrollLeft !== left)) {
        node.scrollTop = top;
        node.scrollLeft = left;
      }
    });
    if (Math.abs(window.scrollY - position.y) > 1 ||
        Math.abs(window.scrollX - position.x) > 1) {
      // Force an instant correction even if the admin theme enables smooth
      // scrolling globally; otherwise the correction itself visibly animates.
      try {
        window.scrollTo({ left: position.x, top: position.y, behavior: 'instant' });
      } catch (e) {
        window.scrollTo(position.x, position.y);
      }
    }
  }

  function stabilizePickerOpening(position) {
    restoreEditorScroll(position);
    window.requestAnimationFrame(() => {
      restoreEditorScroll(position);
      window.requestAnimationFrame(() => restoreEditorScroll(position));
    });
    // Google's dialog iframe may finish mounting after the initial frames.
    window.setTimeout(() => restoreEditorScroll(position), 120);
    window.setTimeout(() => restoreEditorScroll(position), 300);
  }

  async function openPicker(e) {
    e.preventDefault();
    // Stop at the button, before WooCommerce's row/metabox handlers can run.
    e.stopPropagation();

    if (pickerOpen) return;
    pickerOpen = true;

    const $btn = $(this);
    const original = $btn.text();
    const startingScroll = captureEditorScroll($btn);

    // Do not disable the focused element: doing so can move the browser's
    // focus and automatically scroll the WordPress edit screen.
    $btn.attr('aria-busy', 'true').text(t('btn_loading', 'Loading...'));

    let pickerWasShown = false;
    const restoreButton = () => {
      pickerOpen = false;
      $btn.removeAttr('aria-busy').text(original);
      stabilizePickerOpening(startingScroll);
    };

    let $scope = $btn.closest(
      '.woocommerce_variation, .woocommerce_variations, .woocommerce_variable_attributes, .woocommerce_options_panel, #woocommerce-product-data'
    );
    if (!$scope.length) {
      $scope = $container;
    }

    try {
      await loadGoogleApi();

      const cfg = await getPickerConfig();
      if (!cfg || !cfg.accessToken || !cfg.apiKey) {
        throw t('error_config', 'Configuration error');
      }

      if (!window.google || !google.picker) {
        throw t('error_picker', 'The Google Drive selection window is not available.');
      }

      if (
        window.gapi &&
        window.gapi.client &&
        window.gapi.client.setToken &&
        cfg.accessToken
      ) {
        window.gapi.client.setToken({ access_token: cfg.accessToken });
      }

      const origin = ddll_picker.origin
        ? ddll_picker.origin
        : window.location.protocol + '//' + window.location.host;

      const docsView = new google.picker.DocsView(google.picker.ViewId.DOCS)
        .setIncludeFolders(true)
        .setSelectFolderEnabled(true);

      // Include shared items as well as the account's own Drive files.
      const builder = new google.picker.PickerBuilder()
        .setOAuthToken(cfg.accessToken)
        .setDeveloperKey(cfg.apiKey)
        .addView(docsView)
        .setOrigin(origin)
        .setTitle(t('picker_title', 'Select from Google Drive'))
        .setLocale(ddll_picker.locale || 'en');

      // Uploads happen inside Google's Picker, not on the WordPress server.
      if (cfg.canUpload === true) {
        if (typeof google.picker.DocsUploadView !== 'function') {
          throw t('error_picker', 'The Google Drive selection window is not available.');
        }
        builder.addView(new google.picker.DocsUploadView().setIncludeFolders(true));
      }

      if (cfg.appId && /^\d+$/.test(String(cfg.appId)) && typeof builder.setAppId === 'function') {
        builder.setAppId(String(cfg.appId));
      }

      const picker = builder
        .setCallback(function (data) {
          const action = data[google.picker.Response.ACTION];
          // LOADED and other intermediate events do not close the dialog.
          // Keep the button guarded until a real selection or cancellation.
          if (action === google.picker.Action.CANCEL) {
            restoreButton();
            return;
          }
          if (action !== google.picker.Action.PICKED) {
            return;
          }

          const docs = data[google.picker.Response.DOCUMENTS] || [];
          if (!docs.length) {
            restoreButton();
            return;
          }

          const doc = docs[0];
          const url = isFolderDoc(doc) ? buildFolderUrl(doc) : buildFileUrl(doc);
          if (!url) {
            alert(t('error_picker', 'The Google Drive selection window is not available.'));
            restoreButton();
            return;
          }

          // If needed, turn on WooCommerce downloads only after selection.
          // Triggering this change before opening Picker would resize the
          // editor and move the page while the dialog was being launched.
          const $global = $scope.find('#_downloadable');
          if ($global.length && !$global.is(':checked')) {
            $global.prop('checked', true).trigger('change');
            setTimeout(() => scheduleScan($scope), 200);
          }

          const $row = $btn.closest('tr, .wc-download-row, .wc-metabox');
          placeUrlInDownloads(
            url,
            $row.length ? $row : $scope,
            currentDownloadName()
          );
          restoreButton();
        })
        .build();

      picker.setVisible(true);
      pickerWasShown = true;
      stabilizePickerOpening(startingScroll);
    } catch (err) {
      alert(
        t('error_picker', 'The Google Drive selection window is not available.') +
          ': ' +
          String(err || '')
      );
    } finally {
      if (!pickerWasShown) {
        restoreButton();
      }
    }
  }
});
