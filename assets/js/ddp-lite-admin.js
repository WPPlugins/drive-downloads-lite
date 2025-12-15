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

      this.$badge = this.$status.find('.wcgdf-badge');
      this.$user = this.$status.find('.wcgdf-user-info');
      this.$token = this.$status.find('.wcgdf-token-info');
      this.$disconnect = $('#drivdoli-disconnect');
    },

    bind() {
      if (!this.$disconnect || !this.$disconnect.length) {
        return;
      }

      this.$disconnect.on('click', (e) => {
        e.preventDefault();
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

      $.post(
        ddll_admin.ajax_url,
        {
          action: 'drivdoli_get_connection_status',
          nonce: ddll_admin.nonce
        },
        (r) => {
          if (r && r.success && r.data) {
            this.updateStatusCard(r.data);
          }
        },
        'json'
      );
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

      if (connected) {
        const user = data.user || {};
        const hasPhoto = !!user.photo;

        $b
          .removeClass('disconnected')
          .addClass('connected')
          .text(t('badge_connected', 'Connected'));

        // User info
        let userHtml = '';
        if (hasPhoto) {
          userHtml +=
            '<img class="wcgdf-user-photo" src="' +
            String(user.photo) +
            '" alt="' +
            (user.name ? String(user.name) : '') +
            '">';
        }
        userHtml += '<div class="wcgdf-user-details">';
        userHtml += '<h3>' + (user.name ? String(user.name) : '') + '</h3>';
        userHtml += '<p>' + (user.email ? String(user.email) : '') + '</p>';
        userHtml += '</div>';
        $u.html(userHtml);

        // Token info
        const hasRefresh = !!data.has_refresh_token;
        const tokenText = data.token_expires || '';

        let tokenHtml = '<p><strong>' +
          t('label_refresh_token', 'Refresh token: ') +
          '</strong>' +
          (hasRefresh ? t('yes_label', 'Yes') : t('no_label', 'No')) +
          '</p>';

        tokenHtml += '<p><strong>' +
          t('label_access_token', 'Access token: ') +
          '</strong>' +
          tokenText +
          '</p>';

        $t.html(tokenHtml);
      } else {
        $b
          .removeClass('connected')
          .addClass('disconnected')
          .text(t('badge_disconnected', 'Not connected'));

        $u.html(
          '<p>' + t('user_no_account', 'No Google account is connected.') + '</p>'
        );

        $t.html(
          '<p>' + t('token_none', 'No tokens available.') + '</p>'
        );
      }
    },

    disconnect() {
      if (!ddll_admin.ajax_url || !ddll_admin.nonce || !this.$disconnect) {
        return;
      }

      const $btn = this.$disconnect;
      if (!$btn.length) {
        return;
      }

      const original = $btn.text();
      $btn.addClass('wcgdf-loading').prop('disabled', true).text(t('processing', 'Working...'));

      $.post(
        ddll_admin.ajax_url,
        {
          action: 'drivdoli_disconnect',
          nonce: ddll_admin.nonce
        },
        (r) => {
          if (r && r.success) {
            alert(t('alert_disconnected', 'Account disconnected.'));
            window.location.reload();
          } else {
            alert(t('error_disconnect', 'Error while disconnecting.'));
          }
        },
        'json'
      )
        .fail(() => {
          alert(t('error_connection', 'Connection error.'));
        })
        .always(() => {
          $btn.removeClass('wcgdf-loading').prop('disabled', false).text(original);
        });
    }
  };

  ddll.init();
});
