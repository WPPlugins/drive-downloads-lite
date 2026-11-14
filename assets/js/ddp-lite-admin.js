jQuery(function ($) {
  'use strict';

  if (typeof ddll_admin === 'undefined') {
    return;
  }

  const i18n = ddll_admin.i18n || {};
  const t = (key, fallback) =>
    typeof i18n[key] === 'string' ? i18n[key] : fallback;

  const ddll = {
    $status: null,
    $badge: null,
    $user: null,
    $token: null,
    $disconnect: null,
    $test: null,
    $feedback: null,
    statusRequest: null,
    testing: false,
    disconnecting: false,

    init() {
      this.cache();
      this.bind();
      this.loadStatus();
    },

    cache() {
      this.$status = $('#drivdoli-status');
      if (!this.$status.length) {
        this.$status = null;
        return;
      }

      this.$badge = this.$status.find('.ddll-badge');
      this.$user = this.$status.find('.ddll-user-info');
      this.$token = this.$status.find('.ddll-token-info');
      this.$disconnect = $('#drivdoli-disconnect');
      this.$test = $('#drivdoli-test-connection');
      this.$feedback = $('#drivdoli-test-feedback');
    },

    bind() {
      if (this.$test && this.$test.length) {
        this.$test.on('click', (e) => {
          e.preventDefault();
          this.testConnection();
        });
      }
      if (!this.$disconnect || !this.$disconnect.length) {
        return;
      }
      this.$disconnect.on('click', (e) => {
        e.preventDefault();
        if (this.testing || this.disconnecting) return;
        if (!window.confirm(t('confirm_disconnect', 'Disconnect Google Drive account?'))) {
          return;
        }
        this.disconnect();
      });
    },

    loadStatus() {
      if (!ddll_admin.ajax_url || !ddll_admin.nonce || !this.$status) {
        return;
      }

      this.statusRequest = $.ajax({
        url: ddll_admin.ajax_url,
        type: 'POST',
        dataType: 'json',
        timeout: 40000,
        data: { action: 'drivdoli_get_connection_status', nonce: ddll_admin.nonce }
      }).done((r) => {
        if (this.testing || this.disconnecting) return;
        if (r && r.success && r.data) {
          this.updateStatusCard(r.data);
          if (r.data.error) {
            this.showFeedback('error', r.data.error);
          }
        }
      }).fail((xhr, status) => {
        if (!this.testing && !this.disconnecting && status !== 'abort') {
          this.showFeedback('error', t('test_failed', 'Could not verify the Google Drive connection.'));
        }
      });
    },

    updateStatusCard(data) {
      if (!this.$status) {
        return;
      }

      const $b = this.$badge;
      const $u = this.$user;
      const $t = this.$token;

      if (!$b || !$u || !$t) {
        return;
      }

      const connected = !!(data && data.connected);
      const reconnect = !!data.reconnect || (connected && data.picker_ready === false);
      this.setConnectionActions(connected, reconnect);

      this.$status
        .toggleClass('is-connected', connected)
        .toggleClass('is-disconnected', !connected);

      if (connected) {
        const user = data.user || {};
        const hasPhoto = !!user.photo;

        $b
          .removeClass('disconnected')
          .addClass('connected')
          .text(reconnect ? t('badge_reconnect', 'Reconnect required') : t('badge_connected', 'Connected'));

        // User info: build DOM nodes instead of injecting HTML from API data.
        $u.empty();

        if (hasPhoto) {
          const photoUrl = String(user.photo || '');
          if (/^https:\/\//i.test(photoUrl)) {
            $('<img>', {
              class: 'ddll-user-photo',
              src: photoUrl,
              alt: user.name ? String(user.name) : ''
            }).appendTo($u);
          }
        }

        const $details = $('<div>', { class: 'ddll-user-details' });
        $('<h3>').text(user.name ? String(user.name) : '').appendTo($details);
        $('<p>').text(user.email ? String(user.email) : '').appendTo($details);
        if (user.name || user.email) {
          $details.appendTo($u);
        } else {
          $('<p>').text(t('test_failed', 'Could not verify the Google Drive connection.')).appendTo($u);
        }

        // Token info
        const hasRefresh = !!data.has_refresh_token;
        const tokenText = data.token_expires || '';

        // Keep the PHP-rendered values in place; only update changed values.
        // This prevents the status rows flashing or being rebuilt after load.
        const refreshLabel = hasRefresh ? t('yes_label', 'Yes') : t('no_label', 'No');
        let $refreshValue = $t.find('[data-ddll-token-refresh]');
        let $accessValue = $t.find('[data-ddll-token-access]');
        if (!$refreshValue.length || !$accessValue.length) {
          $t.empty();
          const $refreshRow = $('<p>');
          $('<strong>').text(t('label_refresh_token', 'Refresh token:')).appendTo($refreshRow);
          $refreshValue = $('<span>', {'data-ddll-token-refresh': ''}).appendTo($refreshRow);
          $refreshRow.appendTo($t);
          const $accessRow = $('<p>');
          $('<strong>').text(t('label_access_token', 'Access token:')).appendTo($accessRow);
          $accessValue = $('<span>', {'data-ddll-token-access': ''}).appendTo($accessRow);
          $accessRow.appendTo($t);
        }
        if ($refreshValue.text() !== refreshLabel) $refreshValue.text(refreshLabel);
        if ($accessValue.text() !== String(tokenText)) $accessValue.text(String(tokenText));
      } else {
        $b
          .removeClass('connected')
          .addClass('disconnected')
          .text(t('badge_disconnected', 'Not connected'));

        $u.empty().append(
          $('<p>').text(t('user_no_account', 'No Google account is connected.'))
        );

        $t.empty().append(
          $('<p>').text(t('token_none', 'No tokens available.'))
        );
      }
    },

    setConnectionActions(connected, reconnect) {
      const $connect = $('#drivdoli-connect');
      $connect.find('[data-ddll-connect-label]').text(reconnect
        ? t('button_reconnect', 'Reconnect Google Drive') : t('button_connect', 'Connect with Google'));
      $connect.prop('hidden', connected && !reconnect);
      $('#drivdoli-connected').prop('hidden', !connected || reconnect);
      this.$test.add(this.$disconnect).prop('hidden', !connected);
    },

    showFeedback(kind, message) {
      if (!this.$feedback || !this.$feedback.length) return;
      this.$feedback.removeClass('is-success is-error is-loading')
        .addClass('is-' + kind).text(String(message || '')).prop('hidden', false);
    },

    testConnection() {
      if (!ddll_admin.ajax_url || !ddll_admin.nonce || !this.$test || !this.$test.length) return;
      if (this.testing || this.disconnecting || this.$test.prop('disabled')) return;
      const $btn = this.$test;
      this.testing = true;
      if (this.statusRequest && this.statusRequest.readyState !== 4) {
        this.statusRequest.abort();
      }
      $btn.prop('disabled', true).addClass('ddll-loading');
      this.$disconnect.prop('disabled', true);
      this.showFeedback('loading', t('testing', 'Checking connection...'));
      $.ajax({
        url: ddll_admin.ajax_url,
        type: 'POST',
        dataType: 'json',
        timeout: 55000,
        data: { action: 'drivdoli_test_connection', nonce: ddll_admin.nonce }
      }).done((response) => {
        if (response && response.success && response.data && response.data.verified) {
          this.updateStatusCard(response.data);
          const user = response.data.user || {};
          const detail = user.email ? ' ' + String(user.email) : '';
          if (response.data.can_upload === false) {
            $('#drivdoli-connect').prop('hidden', false).find('[data-ddll-connect-label]').text(t('button_reconnect', 'Reconnect Google Drive'));
          }
          const message = response.data.can_upload === false
            ? t('test_read_only', 'Browsing works. Reconnect with permission to upload files and create folders.')
            : t('test_success', 'Google Drive access and OAuth renewal verified.');
          this.showFeedback('success', message + detail);
          return;
        }
        const data = response && response.data;
        if (data && data.reconnect) {
          this.setConnectionActions(true, true);
          this.$badge.text(t('badge_reconnect', 'Reconnect required'));
        }
        const reason = typeof data === 'string' ? data : (data && data.message);
        this.showFeedback('error', reason || t('test_failed', 'Could not verify the Google Drive connection.'));
      }).fail((xhr) => {
        const reason = xhr && xhr.responseJSON && typeof xhr.responseJSON.data === 'string'
          ? xhr.responseJSON.data : '';
        this.showFeedback('error', reason || t('test_failed', 'Could not verify the Google Drive connection.'));
      }).always(() => {
        this.testing = false;
        $btn.prop('disabled', false).removeClass('ddll-loading');
        this.$disconnect.prop('disabled', false);
      });
    },

    disconnect() {
      if (!ddll_admin.ajax_url || !ddll_admin.nonce || !this.$disconnect || this.testing || this.disconnecting) {
        return;
      }

      const $btn = this.$disconnect;
      if (!$btn.length) {
        return;
      }

      const originalHtml = $btn.html();
      this.disconnecting = true;
      if (this.statusRequest && this.statusRequest.readyState !== 4) {
        this.statusRequest.abort();
      }
      this.$test.prop('disabled', true);
      $btn.addClass('ddll-loading').prop('disabled', true).text(t('processing', 'Working...'));

      $.ajax({
        url: ddll_admin.ajax_url,
        type: 'POST',
        dataType: 'json',
        timeout: 40000,
        data: { action: 'drivdoli_disconnect', nonce: ddll_admin.nonce }
      })
        .done((r) => {
          if (r && r.success) {
            alert(r.data && r.data.warning ? String(r.data.warning) : t('alert_disconnected', 'Account disconnected.'));
            window.location.reload();
          } else {
            alert(t('error_disconnect', 'Error while disconnecting.'));
          }
        })
        .fail(() => {
          alert(t('error_connection', 'Connection error.'));
        })
        .always(() => {
          this.disconnecting = false;
          this.$test.prop('disabled', false);
          $btn.removeClass('ddll-loading').prop('disabled', false).html(originalHtml);
        });
    }
  };

  ddll.init();
});
