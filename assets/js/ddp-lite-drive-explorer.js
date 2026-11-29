/* Drive Downloads Lite: integrated Google Drive explorer using the official Drive API. */
(function (window, document, $) {
  'use strict';
  if (window.DriveDownloadsLiteExplorer && typeof window.DriveDownloadsLiteExplorer.open === 'function') return;
  const FOLDER = 'application/vnd.google-apps.folder';
  // Presentation-only MIME mapping: Drive file permissions and selection never depend on icons.
  function fileAppearance(mimeType) {
    const mime = String(mimeType || '').toLowerCase();
    if (mime === FOLDER) return ['folder', 'dashicons-open-folder'];
    if (mime === 'application/vnd.google-apps.shortcut') return ['shortcut', 'dashicons-admin-links'];
    if (mime === 'application/vnd.google-apps.spreadsheet' || /(?:spreadsheet|excel|csv|tab-separated-values|openxmlformats-officedocument\.spreadsheetml)/.test(mime)) return ['sheet', 'dashicons-media-spreadsheet'];
    if (mime === 'application/vnd.google-apps.presentation' || /(?:presentation|powerpoint|openxmlformats-officedocument\.presentationml)/.test(mime)) return ['slides', 'dashicons-media-interactive'];
    if (mime === 'application/pdf') return ['pdf', 'dashicons-pdf'];
    if (mime.startsWith('image/') || mime === 'application/vnd.google-apps.drawing') return ['image', 'dashicons-format-image'];
    if (mime.startsWith('video/')) return ['video', 'dashicons-format-video'];
    if (mime.startsWith('audio/')) return ['audio', 'dashicons-format-audio'];
    if (/(?:zip|gzip|rar|tar|7z|compressed|archive)/.test(mime)) return ['archive', 'dashicons-media-archive'];
    if (mime === 'application/vnd.google-apps.document' || mime === 'application/vnd.google-apps.form' || /(?:msword|wordprocessingml|opendocument\.text|rtf)/.test(mime)) return ['document', 'dashicons-media-document'];
    if (/(?:javascript|json|xml|html|css|x-php|x-python|x-sh|typescript)/.test(mime)) return ['code', 'dashicons-media-code'];
    if (mime.startsWith('text/')) return ['document', 'dashicons-media-text'];
    return ['other', 'dashicons-media-default'];
  }
  const API = 'https://www.googleapis.com/drive/v3/';
  const UPLOAD_API = 'https://www.googleapis.com/upload/drive/v3/files';
  const UPLOAD_IDLE_TIMEOUT = 120000;
  const DRIVE_REQUEST_TIMEOUT = 45000;
  const locales = {
    en: {title:'Google Drive',close:'Close',my:'My Drive',drives:'Shared drives',recent:'Recent',search:'Search files and folders',list:'List',grid:'Grid',name:'Name',modified:'Last modified',select:'Use selected',cancel:'Cancel',upload:'Upload files',newFolder:'New Folder',folderName:'Folder name',create:'Create Folder',enterFolderName:'Enter a folder name.',folderInvalidName:'The folder name contains invalid characters.',folderTooLong:'The folder name is too long (maximum 255 characters).',folderCreated:'Folder created successfully.',invalidConnection:'Invalid Google Drive connection.',folderCreateError:'Could not create the folder.',empty:'No items found',loading:'Loading files…',more:'Load more',selected:'selected',selectedOne:'selected',open:'Open folder',error:'Could not load Google Drive files.',uploadError:'Upload failed. Please try again.',rootOnly:'Only items directly in My Drive are allowed by this product.',sort:'Sort by',goRoot:'Return to root',sessionExpired:'Your Google Drive session has expired. Reconnect your account and try again.',trash:'Move to trash',trashTitle:'Move to Google Drive trash',trashConfirm:'Move to trash',trashWarning:'These items will be moved to Google Drive trash. Products using them may lose access until they are restored. Trashing a folder also affects its contents.',trashSuccess:'Moved to Google Drive trash.',trashError:'Could not move the item to trash.',trashDenied:'You do not have permission to move this item to trash.',trashRetry:'Retry remaining',uploadProgress:'Uploading',uploadFinished:'Upload completed',uploadCount:'of',existingUnavailable:'The linked Google Drive item could not be located in this account.',selectedTitle:'Selected downloads',clearSelection:'Clear',removeSelected:'Remove from selection',},
    es: {title:'Google Drive',close:'Cerrar',my:'Mi unidad',drives:'Unidades compartidas',recent:'Recientes',search:'Buscar archivos y carpetas',list:'Lista',grid:'Cuadrícula',name:'Nombre',modified:'Última modificación',select:'Usar seleccionados',cancel:'Cancelar',upload:'Subir archivos',newFolder:'Nueva carpeta',folderName:'Nombre de la carpeta',create:'Crear carpeta',enterFolderName:'Introduce el nombre de la carpeta.',folderInvalidName:'El nombre contiene caracteres no permitidos.',folderTooLong:'El nombre supera los 255 caracteres.',folderCreated:'Carpeta creada correctamente.',invalidConnection:'La conexión con Google Drive no es válida.',folderCreateError:'No se pudo crear la carpeta.',empty:'No hay elementos',loading:'Cargando archivos…',more:'Cargar más',selected:'seleccionados',selectedOne:'seleccionado',open:'Abrir carpeta',error:'No se pudieron cargar los archivos de Google Drive.',uploadError:'La subida ha fallado. Inténtalo de nuevo.',rootOnly:'Este producto solo permite elementos directamente en Mi unidad.',sort:'Ordenar por',goRoot:'Volver al inicio',sessionExpired:'La sesión de Google Drive ha caducado. Vuelve a conectar tu cuenta e inténtalo otra vez.',trash:'Mover a la papelera',trashTitle:'Mover a la papelera de Google Drive',trashConfirm:'Mover a la papelera',trashWarning:'Los elementos se moverán a la papelera de Google Drive. Los productos que los utilicen pueden perder el acceso hasta que se restauren. Al mover una carpeta a la papelera, su contenido también dejará de estar disponible.',trashSuccess:'Elementos movidos a la papelera de Google Drive.',trashError:'No se pudo mover el elemento a la papelera.',trashDenied:'No tienes permiso para mover este elemento a la papelera.',trashRetry:'Reintentar pendientes',uploadProgress:'Subiendo',uploadFinished:'Subida completada',uploadCount:'de',existingUnavailable:'No se pudo localizar el elemento vinculado en esta cuenta de Google Drive.',selectedTitle:'Descargas seleccionadas',clearSelection:'Limpiar',removeSelected:'Quitar de la selección',},
    fr: {title:'Google Drive',close:'Fermer',my:'Mon Drive',drives:'Drives partagés',recent:'Récents',search:'Rechercher des fichiers et dossiers',list:'Liste',grid:'Grille',name:'Nom',modified:'Dernière modification',select:'Utiliser la sélection',cancel:'Annuler',upload:'Importer des fichiers',newFolder:'Nouveau dossier',folderName:'Nom du dossier',create:'Créer le dossier',enterFolderName:'Saisissez un nom de dossier.',folderInvalidName:'Le nom contient des caractères non valides.',folderTooLong:'Le nom dépasse 255 caractères.',folderCreated:'Dossier créé avec succès.',invalidConnection:'La connexion à Google Drive n’est pas valide.',folderCreateError:'Impossible de créer le dossier.',empty:'Aucun élément trouvé',loading:'Chargement…',more:'Afficher plus',selected:'sélectionnés',selectedOne:'sélectionné',open:'Ouvrir le dossier',error:'Impossible de charger les fichiers Google Drive.',uploadError:'Échec de l’importation. Veuillez réessayer.',rootOnly:'Seuls les éléments à la racine de Mon Drive sont autorisés.',sort:'Trier par',goRoot:'Retour à la racine',sessionExpired:'La session Google Drive a expiré. Reconnectez votre compte et réessayez.',trash:'Déplacer vers la corbeille',trashTitle:'Déplacer vers la corbeille Google Drive',trashConfirm:'Déplacer vers la corbeille',trashWarning:'Les éléments seront placés dans la corbeille Google Drive. Les produits qui les utilisent risquent de perdre leur accès jusqu’à leur restauration. Le contenu des dossiers déplacés sera également inaccessible.',trashSuccess:'Éléments déplacés vers la corbeille Google Drive.',trashError:'Impossible de déplacer cet élément vers la corbeille.',trashDenied:'Vous n’avez pas l’autorisation de placer cet élément dans la corbeille.',trashRetry:'Réessayer les éléments restants',uploadProgress:'Importation',uploadFinished:'Importation terminée',uploadCount:'sur',existingUnavailable:'Impossible de retrouver l’élément associé dans ce compte Google Drive.',selectedTitle:'Téléchargements sélectionnés',clearSelection:'Tout retirer',removeSelected:'Retirer de la sélection',},
    pt: {title:'Google Drive',close:'Fechar',my:'O meu disco',drives:'Drives partilhados',recent:'Recentes',search:'Pesquisar ficheiros e pastas',list:'Lista',grid:'Grelha',name:'Nome',modified:'Última modificação',select:'Usar seleção',cancel:'Cancelar',upload:'Carregar ficheiros',newFolder:'Nova pasta',folderName:'Nome da pasta',create:'Criar pasta',enterFolderName:'Introduza o nome da pasta.',folderInvalidName:'O nome contém caracteres inválidos.',folderTooLong:'O nome excede 255 caracteres.',folderCreated:'Pasta criada com sucesso.',invalidConnection:'A ligação ao Google Drive não é válida.',folderCreateError:'Não foi possível criar a pasta.',empty:'Nenhum item encontrado',loading:'A carregar…',more:'Carregar mais',selected:'selecionados',selectedOne:'selecionado',open:'Abrir pasta',error:'Não foi possível carregar os ficheiros do Google Drive.',uploadError:'Falha no carregamento. Tente novamente.',rootOnly:'Este produto só permite itens diretamente no Meu disco.',sort:'Ordenar por',goRoot:'Voltar à raiz',sessionExpired:'A sessão do Google Drive expirou. Volte a ligar a conta e tente novamente.',trash:'Mover para o lixo',trashTitle:'Mover para o lixo do Google Drive',trashConfirm:'Mover para o lixo',trashWarning:'Os itens serão movidos para o lixo do Google Drive. Os produtos que os utilizam podem perder o acesso até serem restaurados. O conteúdo das pastas também ficará inacessível.',trashSuccess:'Itens movidos para o lixo do Google Drive.',trashError:'Não foi possível mover o item para o lixo.',trashDenied:'Não tem permissão para mover este item para o lixo.',trashRetry:'Tentar novamente os restantes',uploadProgress:'A carregar',uploadFinished:'Carregamento concluído',uploadCount:'de',existingUnavailable:'Não foi possível localizar o item associado nesta conta do Google Drive.',selectedTitle:'Transferências selecionadas',clearSelection:'Limpar',removeSelected:'Remover da seleção',}
  };
  const uploadText = {
    en: {cancel:'Cancel upload', cancelled:'Upload cancelled. Check Drive before retrying the current file.', stalled:'The upload stopped responding. Check Drive before retrying the current file.'},
    es: {cancel:'Cancelar subida', cancelled:'Subida cancelada. Comprueba Drive antes de volver a subir el archivo actual.', stalled:'La subida dejó de responder. Comprueba Drive antes de volver a subir el archivo actual.'},
    fr: {cancel:'Annuler l’envoi', cancelled:'Envoi annulé. Vérifiez Drive avant de renvoyer le fichier en cours.', stalled:'L’envoi ne répond plus. Vérifiez Drive avant de renvoyer le fichier en cours.'},
    pt: {cancel:'Cancelar carregamento', cancelled:'Carregamento cancelado. Verifique o Drive antes de voltar a carregar o ficheiro atual.', stalled:'O carregamento deixou de responder. Verifique o Drive antes de voltar a carregar o ficheiro atual.'}
  };
  const requestText = {
    en: {timeout:'Google Drive took too long to respond.', readOnly:'Google Drive is now read-only. Reconnect to upload files or create folders.'},
    es: {timeout:'Google Drive tardó demasiado en responder.', readOnly:'Google Drive ahora es de solo lectura. Vuelve a conectar para subir archivos o crear carpetas.'},
    fr: {timeout:'Google Drive a mis trop de temps à répondre.', readOnly:'Google Drive est maintenant en lecture seule. Reconnectez-vous pour importer des fichiers ou créer des dossiers.'},
    pt: {timeout:'O Google Drive demorou demasiado tempo a responder.', readOnly:'O Google Drive está agora em modo só de leitura. Volte a ligar para carregar ficheiros ou criar pastas.'},
  };
  let folderDialogSequence = 0;
  // Preserve the existing editor layout and scroll position while the explorer is open.
  // Keep the sidebar's allocated space (as Pro does) instead of fixing the body.
  let openExplorerCount = 0;
  let backgroundLock = null;
  const naturalCompare = (a,b) => String(a||'').localeCompare(String(b||''), undefined, {numeric:true,sensitivity:'base'});
  function restorePageScroll(position) {
    if (!position) return;
    if (Math.abs(window.scrollX - position.x) > 1 || Math.abs(window.scrollY - position.y) > 1) {
      window.scrollTo({left:position.x, top:position.y, behavior:'instant'});
    }
  }
  function lockEditorBackground() {
    if (++openExplorerCount !== 1) return;
    const body = document.body;
    const scroll = {x:window.scrollX, y:window.scrollY};
    const scrollbarWidth = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
    backgroundLock = {body, scroll, paddingRight:body.style.paddingRight};
    if (scrollbarWidth) {
      const computedPadding = window.getComputedStyle(body).paddingRight;
      body.style.paddingRight = `calc(${computedPadding} + ${scrollbarWidth}px)`;
    }
    document.documentElement.classList.add('ddll-explorer-is-open');
    body.classList.add('ddll-explorer-is-open');
  }
  function unlockEditorBackground() {
    if (!openExplorerCount || --openExplorerCount !== 0 || !backgroundLock) return;
    const previous = backgroundLock;
    backgroundLock = null;
    document.documentElement.classList.remove('ddll-explorer-is-open');
    previous.body.classList.remove('ddll-explorer-is-open');
    previous.body.style.paddingRight = previous.paddingRight;
    restorePageScroll(previous.scroll);
  }
  const idValid = s => typeof s === 'string' && /^[A-Za-z0-9_-]{2,}$/.test(s);
  const escapeQuery = text => String(text).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  const formatSize = (n) => { const value = Number(n || 0); return value ? (value < 1048576 ? Math.ceil(value / 1024) + ' KB' : (value / 1048576).toFixed(1) + ' MB') : '—'; };

  // Read configuration and locale per modal, including any refreshed scopes.
  function open(config) {
    const locale = String(config && config.locale || '').slice(0, 2).toLowerCase();
    const L = Object.assign({}, locales.en, locales[locale], requestText[locale] || requestText.en);
    if (!config || !config.accessToken || typeof config.onSelect !== 'function') return Promise.reject(new Error(L.invalidConnection));
    const prefs = config.prefs || {};
    const selected = new Map();
    const savedSelections = Array.isArray(config.existingSelections) ? config.existingSelections : [];
    savedSelections.forEach(file => {
      if (file && idValid(file.id)) selected.set(file.id, Object.assign({}, file));
    });
    const initiallySaved = new Set(selected.keys());
    const replaceId = idValid(config.replaceId) ? config.replaceId : '';
    const removedSaved = () => [...initiallySaved].filter(id => !selected.has(id));
    const selectNewItem = file => {
      if (!prefs.multiSelect) {
        for (const key of selected.keys()) if (!initiallySaved.has(key)) selected.delete(key);
      }
      if (replaceId && file.id !== replaceId) selected.delete(replaceId);
      selected.set(file.id,file);
    };
    const prior = config.existingSelection && idValid(config.existingSelection.id) ? config.existingSelection : null;
    let priorFile = null;
    let applying = false;
    let uploadController = null;
    const state = { view:'my', folder:'root', driveId:'', crumbs:[], search:'', mode:'list', order:'name_natural', next:'', busy:false, closed:false, controller:null, uploadBusy:false, items:[], lastFocus:document.activeElement, folderBusy:false, deleteBusy:false };
    const $overlay = $('<div class="ddll-explorer-overlay" role="presentation"/>');
    const $dialog = $('<section class="ddll-explorer" role="dialog" aria-modal="true" aria-labelledby="ddll-explorer-title" tabindex="-1"/>');
    const $head = $('<header class="ddll-explorer-head"/>');
    $('<div class="ddll-explorer-heading"><span class="dashicons dashicons-google" aria-hidden="true"></span><strong id="ddll-explorer-title"></strong></div>').find('strong').text(L.title).end().appendTo($head);
    const $close = $('<button type="button" class="ddll-explorer-close"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 5l14 14M19 5L5 19"/></svg></button>').attr('aria-label',L.close).appendTo($head);
    const $layout = $('<div class="ddll-explorer-layout"/>');
    const $side = $('<nav class="ddll-explorer-side" aria-label="Google Drive"/>');
    const $main = $('<div class="ddll-explorer-main"/>');
    const $toolbar = $('<div class="ddll-explorer-toolbar"/>');
    const $search = $('<input type="search" autocomplete="off"/>').attr('placeholder', L.search);
    const $searchForm = $('<form role="search" class="ddll-explorer-search"/>').append($search).appendTo($toolbar);
    const $list = $('<button class="ddll-explorer-view-toggle" type="button" title="" aria-label=""/>').attr({title:L.list,'aria-label':L.list}).html('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/></svg>').appendTo($toolbar);
    const $grid = $('<button class="ddll-explorer-view-toggle" type="button" title="" aria-label=""/>').attr({title:L.grid,'aria-label':L.grid}).html('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/></svg>').appendTo($toolbar);
    const $crumbs = $('<div class="ddll-explorer-crumbs"/>');
    const $actions = $('<div class="ddll-explorer-actions"/>');
    const $sort = $('<select class="ddll-explorer-sort" aria-label=""/>').attr('aria-label',L.sort).append($('<option value="name_natural"/>').text(L.name)).append($('<option value="modifiedTime desc"/>').text(L.modified)).appendTo($actions);
    const actionLabel = (button, icon, label) => button.append(
      $('<span class="ddll-explorer-action-icon" aria-hidden="true"/>').html(icon),
      $('<span/>').text(label)
    );
    const actionSvg = {
      upload: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 16V3m0 0-4 4m4-4 4 4M4 15v4a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4"/></svg>',
      folder: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>',
      trash: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 10v7m4-7v7"/></svg>'
    };
    const $upload = actionLabel($('<button class="ddll-explorer-action ddll-explorer-upload" type="button"/>').appendTo($actions), actionSvg.upload, L.upload);
    const $newFolder = actionLabel($('<button class="ddll-explorer-action ddll-explorer-new-folder" type="button"/>').appendTo($actions), actionSvg.folder, L.newFolder);
    const $trashSelected = actionLabel($('<button class="ddll-explorer-action ddll-explorer-trash-selected" type="button"/>').appendTo($actions), actionSvg.trash, L.trash);
    if (config.canManage !== true) $trashSelected.hide();
    const $fileInput = $('<input type="file" multiple hidden/>').appendTo($actions);
    const $content = $('<div class="ddll-explorer-content" aria-live="polite"/>');
    const $more = $('<button type="button" class="button ddll-explorer-more" hidden/>').text(L.more);
    const $progress = $('<div class="ddll-explorer-progress" role="status" hidden/>');
    const $progressHeader = $('<div class="ddll-explorer-progress-heading"/>').appendTo($progress);
    const $progressLabel = $('<span class="ddll-explorer-progress-label"/>').appendTo($progressHeader);
    const $progressPercent = $('<strong class="ddll-explorer-progress-percent"/>').appendTo($progressHeader);
    const $progressTrack = $('<div class="ddll-explorer-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"/>').appendTo($progress);
    const $progressBar = $('<div class="ddll-explorer-progress-bar"/>').appendTo($progressTrack);
    const $message = $('<div class="ddll-explorer-message" role="status"/>');
    const $foot = $('<footer class="ddll-explorer-foot"/>');
    const $count = $('<span class="ddll-explorer-count" aria-live="polite"/>').appendTo($foot);
    $('<span class="ddll-explorer-foot-spacer"/>').appendTo($foot);
    const $cancel = $('<button type="button" class="button"/>').text(L.cancel).appendTo($foot);
    const $apply = $('<button type="button" class="button button-primary"/>').text(L.select).appendTo($foot);
    const transferLabels = uploadText[String(config.locale || '').slice(0,2).toLowerCase()] || uploadText.en;
    $main.append($toolbar,$crumbs,$actions,$progress,$message,$content,$more);
    $layout.append($side,$main); $dialog.append($head,$layout,$foot); $overlay.append($dialog); lockEditorBackground(); $('body').append($overlay);
    restorePageScroll(backgroundLock && backgroundLock.scroll);
    const focus = () => { try { $dialog[0].focus({preventScroll:true}); } catch (_) { $dialog[0].focus(); } };
    focus();
    restorePageScroll(backgroundLock && backgroundLock.scroll);
    const itemAllowed = f => prefs.content === 'folders' ? f.mimeType === FOLDER : (prefs.content === 'files' ? f.mimeType !== FOLDER : true);
    const nav = [ ['my',L.my], ...(config.supportsAllDrives ? [['drives',L.drives]] : []), ['recent',L.recent] ];
    const navIcons = {drives:'dashicons-networking',recent:'dashicons-clock'};
    // Use the same My Drive SVG as the Pro explorer.
    const myDriveIcon = '<svg class="ddll-explorer-nav-drive" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 2H5C3.9 2 3 2.9 3 4v16c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2Zm0 18H5v-1h14v1Zm0-3H5V4h14v13Z"/><path d="M13.12 6h-2.24c-.33 0-.61.19-.8.47l-2.94 5.14c-.14.28-.14.61 0 .89l1.12 1.96c.14.28.47.47.8.47h5.98c.33 0 .61-.19.79-.47l1.12-1.96c.14-.28.14-.61 0-.89l-3.03-5.14c-.14-.28-.47-.47-.8-.47Zm-2.94 6.07 1.87-3.17 1.82 3.17h-3.69Z"/></svg>';
    nav.forEach(([v,label]) => {
      $('<button type="button" class="ddll-explorer-nav"/>').attr('data-view',v)
        .append(v === 'my' ? $(myDriveIcon) : $('<span class="dashicons" aria-hidden="true"/>').addClass(navIcons[v]), $('<span/>').text(label))
        .appendTo($side).on('click',()=>switchView(v));
    });
    // Lite connects a single account; a compact selection panel is enough.
    // Removing entries from this list never deletes files from Google Drive.
    const $selectedPanel = $('<section class="ddll-explorer-selected-panel" hidden/>').attr('aria-label',L.selectedTitle).appendTo($side);
    const $selectedHead = $('<div class="ddll-explorer-selected-head"/>').appendTo($selectedPanel);
    $('<span class="ddll-explorer-selected-title"/>').text(L.selectedTitle).appendTo($selectedHead);
    const $selectedTotal = $('<span class="ddll-explorer-selected-total"/>').appendTo($selectedHead);
    const $clearSelection = $('<button type="button" class="ddll-explorer-selected-clear"/>').text(L.clearSelection).appendTo($selectedHead);
    const $selectedList = $('<div class="ddll-explorer-selected-list"/>').appendTo($selectedPanel);
    let selectedSignature = '';
    function renderSelectedPanel(locked) {
      const entries = [...selected.values()];
      $selectedPanel.prop('hidden',!entries.length);
      if (!entries.length) {$selectedList.empty();selectedSignature='';return;}
      $selectedTotal.text(String(entries.length));
      $clearSelection.prop('disabled',locked);
      const signature = JSON.stringify(entries.map(f=>[f.id,f.name,f.mimeType]));
      if (signature===selectedSignature) {
        $selectedList.find('.ddll-explorer-selected-remove').prop('disabled',locked);
        return;
      }
      selectedSignature=signature;
      $selectedList.empty();
      entries.forEach(file=>{
        const $entry = $('<div class="ddll-explorer-selected-entry"/>').appendTo($selectedList);
        const [type,icon] = fileAppearance(file.mimeType);
        $('<span class="dashicons ddll-explorer-file-icon" aria-hidden="true"/>').addClass('type-'+type).addClass(icon).appendTo($entry);
        $('<span class="ddll-explorer-selected-name"/>').text(file.name||file.id).attr('title',file.name||file.id).appendTo($entry);
        $('<button type="button" class="ddll-explorer-selected-remove"/>')
          .attr({'aria-label':L.removeSelected+': '+(file.name||file.id),title:L.removeSelected})
          .html('<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 5l10 10M15 5 5 15"/></svg>')
          .prop('disabled',locked).appendTo($entry).on('click',()=>{
            if (applying || state.closed || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy) return;
            selected.delete(file.id);renderItems();updateCount();
          });
      });
    }
    $clearSelection.on('click',()=>{
      if (applying || state.closed || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy) return;
      selected.clear();renderItems();updateCount();
    });
    const canTrash = file => config.canManage === true && !!(file && file.capabilities && file.capabilities.canTrash === true && idValid(file.id));
    const updateCount = () => {
      const locked = applying || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy;
      $count.text(`${selected.size} ${selected.size===1 ? L.selectedOne : L.selected}`);
      $apply.prop('disabled', (!selected.size && !removedSaved().length) || locked);
      $apply.attr('aria-busy', String(applying));
      $close.add($cancel).prop('disabled', applying);
      renderSelectedPanel(locked);
      $newFolder.prop('disabled', locked || !!state.search || config.canUpload !== true || (state.view === 'shared' && state.folder === 'root'));
      $upload.prop('disabled', locked || config.canUpload !== true);
      $trashSelected.prop('disabled', !selected.size || locked || ![...selected.values()].every(canTrash));
      $upload.toggle(config.canUpload === true && prefs.content !== 'folders');
      $newFolder.toggle(config.canUpload === true && !state.search &&
        ((state.view === 'my' && (!prefs.rootOnly || state.folder === 'root')) ||
         (state.view === 'drives' && !!state.driveId) || (state.view === 'shared' && state.folder !== 'root')));
    };
    function progress(percent, label) {
      const value=Math.max(0,Math.min(100,Math.floor(Number(percent)||0)));
      $progress.prop('hidden',false);
      $progressLabel.text(String(label||''));
      $progressPercent.text(value+'%');
      $progressTrack.attr({'aria-valuenow':String(value),'aria-valuetext':String(label||'')+' '+value+'%'});
      $progressBar.css('width',value+'%');
    }
    const info = (msg, error=false) => $message.toggleClass('is-error',error).text(String(msg||''));
    let $folderDialog = null;
    let $trashDialog = null;
    const focusWithoutScroll = element => {
      if (!element) return;
      try { element.focus({preventScroll:true}); } catch (_) { element.focus(); }
    };
    function dismissFolderDialog() {
      if (!$folderDialog || state.folderBusy) return;
      $folderDialog.remove();
      $folderDialog = null;
      focusWithoutScroll($newFolder[0]);
    }
    function showFolderDialog() {
      if (applying || $folderDialog || $trashDialog || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy || state.search) return;
      const unique = 'ddll-new-folder-' + (++folderDialogSequence);
      const $layer = $('<div class="ddll-explorer-folder-layer"/>');
      const $form = $('<form class="ddll-explorer-folder-dialog" role="dialog" aria-modal="true" novalidate/>').attr('aria-labelledby',unique+'-title');
      const $title = $('<h3/>').attr('id',unique+'-title').text(L.newFolder);
      const $label = $('<label/>').attr('for',unique+'-name').text(L.folderName);
      const $input = $('<input type="text" autocomplete="off" maxlength="255" required/>').attr({'id':unique+'-name','aria-describedby':unique+'-error'});
      const $error = $('<p class="ddll-explorer-folder-error" role="alert"/>').attr('id',unique+'-error');
      const $footer = $('<div class="ddll-explorer-folder-buttons"/>');
      const $cancelFolder = $('<button type="button" class="button"/>').text(L.cancel);
      const $createFolder = $('<button type="submit" class="button button-primary ddll-explorer-create-folder"/>').text(L.create);
      const $spinner = $('<span class="ddll-explorer-folder-spinner" aria-hidden="true"/>');
      $createFolder.prepend($spinner);
      $footer.append($cancelFolder,$createFolder);
      $form.append($title,$label,$input,$error,$footer);
      $folderDialog = $layer.append($form).appendTo($dialog);
      $cancelFolder.on('click',dismissFolderDialog);
      $layer.on('mousedown',e=>{if(e.target===$layer[0])dismissFolderDialog();});
      $input.on('input',()=>{$error.text('');$input.removeAttr('aria-invalid');});
      $form.on('submit',async function(e) {
        e.preventDefault();
        if (state.folderBusy || state.deleteBusy || state.busy || state.uploadBusy || state.closed) return;
        const name=String($input.val()||'').trim();
        let validationError='';
        if (!name) validationError=L.enterFolderName;
        else if (Array.from(name).length>255) validationError=L.folderTooLong;
        else if (/[\u0000-\u001f\u007f]/.test(name)) validationError=L.folderInvalidName;
        if (validationError) {
          $error.text(validationError);$input.attr('aria-invalid','true');
          focusWithoutScroll($input[0]);return;
        }
        // Keep the destination fixed throughout the Google API request.
        const parent=state.folder==='root' ? (state.view==='drives' ? state.driveId : 'root') : state.folder;
        if (!parent || (state.view==='shared'&&state.folder==='root')) {
          $error.text(L.goRoot);return;
        }
        state.folderBusy=true;
        updateCount();
        $form.attr('aria-busy','true').addClass('is-creating');
        $input.prop('disabled',true);
        $cancelFolder.prop('disabled',true);
        $createFolder.prop('disabled',true);
        $error.text('');
        try {
          // supportsAllDrives is necessary when the destination belongs to a shared drive.
          const created=await request('files',Object.assign({
            fields:'id,name,mimeType,parents,driveId,webViewLink,resourceKey,ownedByMe,modifiedTime,capabilities(canAddChildren,canTrash)'
          }, config.supportsAllDrives ? {supportsAllDrives:'true'} : {}),{
            method:'POST',headers:{'Content-Type':'application/json; charset=UTF-8'},
            body:JSON.stringify({name,mimeType:FOLDER,parents:[parent]})
          });
          if (!created || !idValid(created.id) || created.mimeType!==FOLDER) throw new Error(L.folderCreateError);
          // Drive has confirmed creation. Update the visible directory immediately,
          // including folders that would fall outside the first API results page.
          const scrollTop=$content.scrollTop();
          const scrollLeft=$content.scrollLeft();
          if (!state.items.some(item=>item.id===created.id)) state.items.push(created);
          state.items.sort(compareItems);
          renderItems();
          $content.scrollTop(scrollTop).scrollLeft(scrollLeft);
          state.folderBusy=false;
          updateCount();
          dismissFolderDialog();
          info(L.folderCreated);
        } catch (err) {
          if ($folderDialog) {
            const message=String(err&&err.message||'');
            $error.text(message && message!==L.folderCreateError ? L.folderCreateError+' '+message : L.folderCreateError);
          }
        } finally {
          state.folderBusy=false;
          $form.removeAttr('aria-busy').removeClass('is-creating');
          $input.prop('disabled',false);
          $cancelFolder.prop('disabled',false);
          $createFolder.prop('disabled',false);
          if ($folderDialog) focusWithoutScroll($input[0]);
          updateCount();
        }
      });
      focusWithoutScroll($input[0]);
    }
    function close() {
      if (applying || state.closed || state.folderBusy || state.deleteBusy || state.uploadBusy) return;
      if ($trashDialog) { $trashDialog.remove(); $trashDialog=null; }
      if ($folderDialog) { $folderDialog.remove(); $folderDialog=null; }
      state.closed=true;
      if (state.controller) state.controller.abort();
      $overlay.remove();
      unlockEditorBackground();
      if (state.lastFocus && state.lastFocus.isConnected) { try { state.lastFocus.focus({preventScroll:true}); } catch (_) {} }
      document.removeEventListener('keydown', keydown, true);
      if (config.onClose) config.onClose();
    }
    function keydown(e) {
      if (state.closed) return;
      if (e.key === 'Escape') {
        if ($folderDialog) {
          e.preventDefault(); e.stopPropagation(); dismissFolderDialog();
          return;
        }
        if ($trashDialog) {
          e.preventDefault(); e.stopPropagation(); dismissTrashDialog();
          return;
        }
        e.preventDefault(); e.stopPropagation();
        if (uploadController) uploadController.abort();
        else close();
      }
      if (e.key === 'Tab') {
        const $scope = $folderDialog || $trashDialog || $dialog;
        const candidates=$scope.find('button:not(:disabled):visible,input:not(:disabled):visible,select:not(:disabled):visible').toArray();
        if (!candidates.length) return;
        const first=candidates[0], last=candidates[candidates.length-1];
        if (($folderDialog || $trashDialog) && !$scope[0].contains(document.activeElement)) {e.preventDefault();focusWithoutScroll(first);}
        else if (e.shiftKey && document.activeElement===first) {e.preventDefault();focusWithoutScroll(last);}
        else if (!e.shiftKey && document.activeElement===last) {e.preventDefault();focusWithoutScroll(first);}
      }
    }
    document.addEventListener('keydown', keydown, true);
    $close.on('click',close);
    $cancel.on('click',()=>{ if (uploadController) uploadController.abort(); else close(); });
    $overlay.on('mousedown',function(e){if(e.target===$overlay[0] && !state.uploadBusy && !state.deleteBusy) close();});
    $list.on('click',()=>{ state.mode='list';renderItems(); }); $grid.on('click',()=>{ state.mode='grid';renderItems(); });
    $sort.on('change',()=>{state.order=$sort.val();load(false);});
    $searchForm.on('submit',e=>{e.preventDefault();state.search=$search.val().trim().slice(0,200);load(false);});
    $more.on('click',()=>load(true));
    $apply.on('click',async()=>{
      if (applying || (!selected.size && !removedSaved().length) || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy) return;
      applying=true;
      updateCount();
      try {
        // A product's top-level-only rule applies to My Drive even when files
        // are selected from search or recent results.
        const docs=[...selected.values()];
        if (prefs.rootOnly) {
          let rootId = idValid(config.rootId) ? config.rootId : '';
          for (const file of docs) {
            if (file.driveId || file.ownedByMe === false) continue;
            const meta=await request('files/'+encodeURIComponent(file.id),{fields:'id,parents,driveId,ownedByMe',supportsAllDrives:'true'});
            if (meta.driveId || meta.ownedByMe === false) continue;
            const parents=Array.isArray(meta.parents)?meta.parents:[];
            // The Drive API returns the actual root ID in parents, not the 'root' alias.
            if (!rootId) {
              const root = await request('files/root', {fields:'id'});
              if (!root || !idValid(root.id)) throw new Error(L.rootOnly);
              rootId = root.id;
              config.rootId = rootId;
            }
            if (!parents.includes(rootId)) throw new Error(L.rootOnly);
          }
        }
        await config.onSelect(docs,removedSaved());
        applying=false;
        close();
      } catch (e) {
        applying=false;
        info(e.message||String(e),true);
        updateCount();
      }
    });
    function apiUrl(path, params) { const u=new URL(API+path); Object.entries(params||{}).forEach(([k,v])=>{if(v!==''&&v!==null&&v!==undefined)u.searchParams.set(k,String(v));});return u.href; }
    let refreshPromise = null;
    async function renewAccessToken() {
      if (typeof config.refreshAccessToken !== 'function' || state.closed) throw new Error(L.sessionExpired);
      if (!refreshPromise) {
        refreshPromise = Promise.resolve().then(()=>config.refreshAccessToken()).then(next=>{
          if (!next || typeof next.accessToken !== 'string' || !next.accessToken) throw new Error(L.sessionExpired);
          config.accessToken = next.accessToken;
          config.canUpload = next.canUpload === true;
          if (!state.closed) updateCount();
        }).finally(()=>{refreshPromise=null;});
      }
      await refreshPromise;
      if (state.closed) throw new Error(L.sessionExpired);
    }
    async function authFetch(url, options = {}) {
      const method = options.method || 'GET';
      const makeRequest = () => {
        if (method !== 'GET' && config.canUpload !== true) throw new Error(L.readOnly);
        return window.fetch(url, Object.assign({credentials:'omit',cache:'no-store'}, options, {
          headers:Object.assign({'Authorization':'Bearer '+config.accessToken}, options.headers)
        }));
      };
      let response = await makeRequest();
      // Retry exactly once on a confirmed Google 401. Never retry a network failure
      // or an ambiguous POST/PUT response, where Google might have created an item.
      if (response.status === 401 && typeof config.refreshAccessToken === 'function' && !state.closed) {
        await renewAccessToken();
        response = await makeRequest();
      }
      if (!response.ok) {
        let reason='Google Drive HTTP '+response.status;
        try {const j=await response.json(); if(j.error&&j.error.message) reason=j.error.message;}catch(_){}
        if (response.status === 401) reason = L.sessionExpired;
        throw new Error(reason);
      }
      return response;
    }
    async function request(path, params, options = {}) {
      const controller = new AbortController();
      const parent = options.signal;
      const cancel = () => controller.abort();
      if (parent && parent.aborted) cancel();
      else if (parent) parent.addEventListener('abort', cancel, {once:true});
      let deadline;
      const timeout = new Promise((resolve, reject) => {
        deadline = setTimeout(() => {
          reject(new Error(L.timeout));
          cancel();
        }, DRIVE_REQUEST_TIMEOUT);
      });
      try {
        const response = authFetch(apiUrl(path, params), Object.assign({}, options, {signal:controller.signal}));
        return await Promise.race([response.then(result => result.json()), timeout]);
      } finally {
        clearTimeout(deadline);
        if (parent) parent.removeEventListener('abort', cancel);
      }
    }
    const fields='nextPageToken,incompleteSearch,files(id,name,mimeType,parents,webViewLink,resourceKey,ownedByMe,driveId,size,modifiedTime,iconLink,capabilities(canDownload,canAddChildren,canTrash))';
    function queryArgs(more) {
      const q=["trashed = false"];
      const p={pageSize:'100',fields,spaces:'drive',orderBy:state.order};
      if (config.supportsAllDrives) {p.supportsAllDrives='true';p.includeItemsFromAllDrives='true';}
      if (state.search) q.push("name contains '"+escapeQuery(state.search)+"'");
      else if (state.view==='my') q.push("'"+escapeQuery(state.folder)+"' in parents");
      else if (state.view==='shared') { if(state.folder==='root') q.push('sharedWithMe = true'); else q.push("'"+escapeQuery(state.folder)+"' in parents"); }
      else if (state.view==='drives') q.push("'"+escapeQuery(state.folder)+"' in parents");
      if (prefs.rootOnly && state.view==='my' && !state.search && state.folder==='root') { /* root only applies to navigation, not the list. */ }
      p.q=q.join(' and ');
      if (state.view==='drives' && config.supportsAllDrives) { p.corpora='drive';p.driveId=state.driveId; }
      else p.corpora='user';
      if (more && state.next) p.pageToken=state.next;
      return p;
    }
    let generation=0;
    async function load(more=false) {
      if (applying || state.closed || state.uploadBusy || state.folderBusy || state.deleteBusy) return;
      if (state.view==='drives' && !state.driveId) return loadDrives();
      const seq=++generation;
      if (state.controller)state.controller.abort();
      state.controller=new AbortController();
      state.busy=true;info(L.loading);updateCount();
      if (!more) {state.items=[];state.next='';$content.empty();}
      try {
        const data=await request('files',queryArgs(more),{signal:state.controller.signal});
        if(state.closed||seq!==generation)return;
        if (!Array.isArray(data.files)) throw new Error(L.error);
        // Do not surface Shared Drive entries through Search/Recent when disabled.
        const visible = config.supportsAllDrives ? data.files : data.files.filter(file => !file.driveId);
        state.items=more ? Array.from(new Map(state.items.concat(visible).map(file=>[file.id,file])).values()) : visible;
        state.next=String(data.nextPageToken||'');
        info(data.incompleteSearch ? L.error : '');
        renderItems();
      } catch(e) { if(!state.closed&&seq===generation&&e.name!=='AbortError') {info(e.message||L.error,true);renderItems();} }
      finally { if(!state.closed&&seq===generation){state.busy=false;updateCount();} }
    }
    function renderCrumbs() {
      $crumbs.empty();
      $('<button type="button" class="button-link"/>').text(nav.find(([v])=>v===state.view)?.[1]||L.my).appendTo($crumbs).on('click',()=>{state.folder='root';state.crumbs=[];if(state.view==='drives')state.driveId='';load(false);});
      state.crumbs.forEach((c,i)=>{ $('<span aria-hidden="true"> / </span>').appendTo($crumbs);$('<button type="button" class="button-link"/>').text(c.name).appendTo($crumbs).on('click',()=>{state.folder=c.id;state.crumbs=state.crumbs.slice(0,i+1);load(false);}); });
    }
    function itemMeta(file){return [file.modifiedTime?new Date(file.modifiedTime).toLocaleDateString(): '', file.mimeType===FOLDER?'':formatSize(file.size)].filter(Boolean).join(' · ');}
    function compareItems(a,b) {
      if (state.order==='modifiedTime desc') {
        const aTime=Date.parse(a.modifiedTime||'')||0;
        const bTime=Date.parse(b.modifiedTime||'')||0;
        if (aTime!==bTime) return bTime-aTime;
      }
      return naturalCompare(a.name,b.name);
    }
    function renderItems() {
      $content.empty().toggleClass('is-grid',state.mode==='grid');
      $list.toggleClass('is-active',state.mode==='list').attr('aria-pressed',state.mode==='list');
      $grid.toggleClass('is-active',state.mode==='grid').attr('aria-pressed',state.mode==='grid');
      $side.find('button').each(function(){$(this).toggleClass('is-active',$(this).attr('data-view')===state.view);});
      renderCrumbs();
      // Keep the saved item visible even when it is beyond Google's first page.
      const items = state.items.slice();
      if (priorFile && selected.has(priorFile.id) && !state.search && state.view==='my') {
        const root = state.folder==='root' ? config.rootId : state.folder;
        if (idValid(root) && Array.isArray(priorFile.parents) && priorFile.parents.includes(root)) {
          const idx = items.findIndex(item => item.id===priorFile.id);
          const entry = idx >= 0 ? items.splice(idx,1)[0] : priorFile;
          items.unshift(entry);
        }
      }
      if (!items.length && !state.busy) $('<div class="ddll-explorer-empty"/>').text(L.empty).appendTo($content);
      items.forEach(file=>{
        if (!idValid(file.id)) return;
        const folder=file.mimeType===FOLDER;
        const canSelect=itemAllowed(file);
        const $item=$('<div class="ddll-explorer-item"/>').toggleClass('is-selected',selected.has(file.id))
          .toggleClass('is-existing-selection',!!(priorFile && priorFile.id === file.id && selected.has(file.id)));
        const $select=$('<input type="checkbox"/>').prop('checked',selected.has(file.id)).prop('disabled',!canSelect).attr('aria-label',L.select+' '+file.name);
        const [fileType, fileIcon] = fileAppearance(file.mimeType);
        const $icon=$('<span class="dashicons ddll-explorer-file-icon" aria-hidden="true"/>').addClass('type-'+fileType).addClass(fileIcon);
        const $name=$('<span class="ddll-explorer-item-name"/>').text(file.name||file.id);
        const $meta=$('<span class="ddll-explorer-item-meta"/>').text(itemMeta(file));
        const $text=$('<span class="ddll-explorer-item-info"/>').append($name,$meta);
        const $open=$('<button type="button" class="ddll-explorer-open"/>').text(folder?L.open:'');
        if(folder) $open.on('click',()=>enterFolder(file)); else $open.remove();
        $select.on('change',()=>{ if (applying) { $select.prop('checked',selected.has(file.id)); return; } if($select.is(':checked')) selectNewItem(file); else selected.delete(file.id); renderItems();updateCount(); });
        $item.append($select,$icon,$text,$open);
        $item.appendTo($content);
        if (folder) $item.on('dblclick',e=>{if(!$(e.target).is('input')) enterFolder(file);});
      });
      $more.prop('hidden',!state.next);updateCount();
    }
    function dismissTrashDialog() {
      if (!$trashDialog || state.deleteBusy) return;
      $trashDialog.remove();
      $trashDialog=null;
      focusWithoutScroll($trashSelected[0]);
    }
    // Move to Google Drive trash (recoverable), never call files.delete.
    // A fresh capability check is required immediately before every mutation.
    function showTrashDialog(files) {
      if (applying || $folderDialog || $trashDialog || state.busy || state.uploadBusy || state.folderBusy || state.deleteBusy || state.closed) return;
      const pending=Array.from(new Map(files.filter(canTrash).map(file=>[file.id,file])).values());
      if (!pending.length) {info(L.trashDenied,true);return;}
      const unique='ddll-trash-'+(++folderDialogSequence);
      const $layer=$('<div class="ddll-explorer-folder-layer"/>');
      const $panel=$('<div class="ddll-explorer-folder-dialog ddll-explorer-trash-dialog" role="dialog" aria-modal="true"/>').attr('aria-labelledby',unique+'-title');
      const $title=$('<h3/>').attr('id',unique+'-title').text(L.trashTitle);
      const $warning=$('<p class="ddll-explorer-trash-warning"/>').text(L.trashWarning);
      const $names=$('<ul class="ddll-explorer-trash-names"/>');
      pending.slice(0,5).forEach(file=>$('<li/>').text(file.name||file.id).appendTo($names));
      if (pending.length>5) $('<li/>').text('+'+(pending.length-5)).appendTo($names);
      const $error=$('<p class="ddll-explorer-folder-error" role="alert"/>');
      const $buttons=$('<div class="ddll-explorer-folder-buttons"/>');
      const $back=$('<button class="button" type="button"/>').text(L.cancel);
      const $confirm=$('<button class="button ddll-explorer-confirm-trash" type="button"/>').text(L.trashConfirm);
      $buttons.append($back,$confirm);
      $panel.append($title,$warning,$names,$error,$buttons);
      $trashDialog=$layer.append($panel).appendTo($dialog);
      $back.on('click',dismissTrashDialog);
      $layer.on('mousedown',e=>{if(e.target===$layer[0])dismissTrashDialog();});
      $confirm.on('click',async()=>{
        if(state.deleteBusy || !pending.length || state.closed)return;
        state.deleteBusy=true;updateCount();
        $panel.attr('aria-busy','true');
        $confirm.prop('disabled',true);$back.prop('disabled',true);
        let removed=0;
        const scrollTop=$content.scrollTop(),scrollLeft=$content.scrollLeft();
        try {
          while(pending.length) {
            const item=pending[0];
            const latest=await request('files/'+encodeURIComponent(item.id),{
              fields:'id,mimeType,name,trashed,capabilities(canTrash)',supportsAllDrives:'true'
            });
            if(!latest || latest.trashed === true || !latest.capabilities || latest.capabilities.canTrash !== true) throw new Error(L.trashDenied);
            const result=await request('files/'+encodeURIComponent(item.id),{
              supportsAllDrives:'true',fields:'id,trashed'
            },{method:'PATCH',headers:{'Content-Type':'application/json; charset=UTF-8'},body:JSON.stringify({trashed:true})});
            if(!result || result.trashed!==true) throw new Error(L.trashError);
            pending.shift();removed++;
            $names.empty();
            pending.slice(0,5).forEach(f=>$('<li/>').text(f.name||f.id).appendTo($names));
            if(pending.length>5)$('<li/>').text('+'+(pending.length-5)).appendTo($names);
            state.items=state.items.filter(file=>file.id!==item.id);
            selected.delete(item.id);
          }
          if (!state.closed) {
            $trashDialog.remove();$trashDialog=null;
            info(L.trashSuccess);
          }
        } catch(err) {
          if (!state.closed) {
            const reason=String(err&&err.message||L.trashError);
            $error.text(L.trashError+' '+reason);
            $confirm.text(L.trashRetry);
            // Already trashed items are removed from pending, so retry does not
            // repeat successfully completed mutations.
          }
        } finally {
          state.deleteBusy=false;
          $panel.removeAttr('aria-busy');
          $confirm.prop('disabled',false);$back.prop('disabled',false);
          if(removed) {
            renderItems();$content.scrollTop(scrollTop).scrollLeft(scrollLeft);
          }
          updateCount();
          if (!$trashDialog) focusWithoutScroll($trashSelected[0]);
        }
      });
      focusWithoutScroll($back[0]);
    }
    $trashSelected.on('click',()=>showTrashDialog([...selected.values()]));
    function enterFolder(file) {
      if (applying||state.uploadBusy||state.folderBusy||state.deleteBusy) return;
      if (state.view==='my'&&prefs.rootOnly) {info(L.rootOnly,true);return;}
      state.folder=file.id;
      state.crumbs.push({id:file.id,name:file.name});
      state.search='';$search.val('');load(false);
    }
    async function loadDrives(){
      const seq=++generation;state.busy=true;info(L.loading);updateCount();$content.empty();
      try {
        const results=[];let token='';let pages=0;
        do {const d=await request('drives',{pageSize:100,fields:'nextPageToken,drives(id,name)',pageToken:token});results.push(...(d.drives||[]));token=d.nextPageToken||'';pages++;}while(token&&pages<10);
        if(state.closed||seq!==generation)return;
        state.items=[];state.next='';info('');
        results.sort((a,b)=>naturalCompare(a.name,b.name));
        results.forEach(d=>{if(!idValid(d.id))return;const $b=$('<button type="button" class="ddll-explorer-drive"/>').append($('<span class="dashicons dashicons-networking" aria-hidden="true"/>'), $('<span/>').text(d.name)).appendTo($content);$b.on('click',()=>{state.driveId=d.id;state.folder=d.id;state.crumbs=[];load(false);});});
        if(!results.length) $content.text(L.empty);
        renderCrumbs();
      }catch(e){if(!state.closed&&seq===generation)info(e.message||L.error,true);}finally{if(!state.closed&&seq===generation){state.busy=false;updateCount();}}
    }
    function switchView(v){if(applying||state.uploadBusy||state.folderBusy||state.deleteBusy||state.closed||(v==='drives'&&!config.supportsAllDrives))return;state.view=v;state.folder='root';state.driveId='';state.crumbs=[];state.search='';state.order=v==='recent'?'modifiedTime desc':'name_natural';$sort.val(state.order);$search.val('');updateCount();load(false);}
    $upload.on('click',()=>{$fileInput.trigger('click');});
    $fileInput.on('change',async()=>{
      const files=Array.from($fileInput[0].files||[]); $fileInput.val('');
      await uploadFiles(files);
    });
    // XMLHttpRequest provides real byte-level progress, unlike fetch upload.
    // Files are sent directly to the resumable Google Drive session URL.
    async function uploadBinary(session, file, onProgress, signal, retried=false) {
      if (config.canUpload !== true) throw new Error(L.readOnly);
      const parsed=new URL(session);
      if (parsed.origin !== 'https://www.googleapis.com' || parsed.username || parsed.password ||
          !/^\/upload\/drive\/v3\/files\/?$/.test(parsed.pathname)) throw new Error(L.uploadError);
      if (signal.aborted) throw new Error(transferLabels.cancelled);
      const response=await new Promise((resolve,reject)=>{
        const xhr=new XMLHttpRequest();
        let idleTimer;
        let timedOut=false;
        const abort=()=>xhr.abort();
        const finish=()=>{
          clearTimeout(idleTimer);
          signal.removeEventListener('abort',abort);
        };
        const resetIdleTimer=()=>{
          clearTimeout(idleTimer);
          idleTimer=setTimeout(()=>{timedOut=true;xhr.abort();},UPLOAD_IDLE_TIMEOUT);
        };
        xhr.open('PUT',session,true);
        xhr.withCredentials=false;
        xhr.setRequestHeader('Authorization','Bearer '+config.accessToken);
        xhr.setRequestHeader('Content-Type',file.type||'application/octet-stream');
        xhr.upload.onprogress=ev=>{
          resetIdleTimer();
          if(ev.lengthComputable)onProgress(Math.min(file.size,ev.loaded));
        };
        xhr.onerror=()=>{finish();reject(new Error(L.uploadError));};
        xhr.onabort=()=>{finish();reject(new Error(timedOut?transferLabels.stalled:transferLabels.cancelled));};
        xhr.onload=()=>{finish();resolve({status:xhr.status,text:xhr.responseText});};
        signal.addEventListener('abort',abort,{once:true});
        resetIdleTimer();
        try { xhr.send(file); }
        catch (error) { finish(); reject(error); }
      });
      if (response.status===401 && !retried) {
        // Authorization was rejected; retrying after refreshing a token is safe.
        await renewAccessToken();
        return uploadBinary(session,file,onProgress,signal,true);
      }
      if (response.status!==200 && response.status!==201) {
        let reason='Google Drive HTTP '+response.status;
        try {const json=JSON.parse(response.text);if(json.error&&json.error.message)reason=json.error.message;}catch(_){}
        if(response.status===401)reason=L.sessionExpired;
        throw new Error(reason);
      }
      let result;
      try {result=JSON.parse(response.text);}catch(_){throw new Error(L.uploadError);}
      if (!result || !idValid(result.id)) throw new Error(L.uploadError);
      return result;
    }
    async function uploadFiles(files) {
      if(applying || config.canUpload !== true || !files.length || state.uploadBusy || state.folderBusy || state.deleteBusy || state.closed)return;
      if (state.view!=='my'&&state.view!=='drives'&&!(state.view==='shared'&&state.folder!=='root')) {info(L.goRoot,true);return;}
      const parent=state.folder==='root'?(state.view==='my'?'root':state.driveId):state.folder;
      if(state.view==='drives'&&!state.driveId) {info(L.goRoot,true);return;}
      const controller=new AbortController();
      uploadController=controller;
      state.uploadBusy=true;updateCount();$cancel.text(transferLabels.cancel);$close.prop('disabled',true);
      const totalWeight=files.reduce((sum,file)=>sum+Math.max(1,file.size),0);
      let completedWeight=0, completedCount=0, uploadErrorMessage='';
      const status=(file,index,loaded)=>{
        const bytes=completedWeight+Math.min(Math.max(1,file.size),loaded||0);
        const value=Math.min(99,Math.floor(bytes/totalWeight*100));
        progress(value,`${L.uploadProgress} ${index+1} ${L.uploadCount} ${files.length}: ${file.name}`);
      };
      try {
        for(let i=0;i<files.length;i++) {
          if (controller.signal.aborted) throw new Error(transferLabels.cancelled);
          const file=files[i];
          status(file,i,0);
          // Resumable uploads stream directly to Google, without passing through WordPress.
          const metadata={name:file.name,parents:[parent]};
          let init;
          let timedOut=false;
          const startTimer=setTimeout(()=>{timedOut=true;controller.abort();},UPLOAD_IDLE_TIMEOUT);
          try {
            init=await authFetch(UPLOAD_API+'?uploadType=resumable&'+(config.supportsAllDrives?'supportsAllDrives=true&':'')+'fields=id,name,mimeType,parents,webViewLink,resourceKey,ownedByMe,driveId,size,modifiedTime,capabilities(canTrash)',{
              method:'POST',headers:{'Content-Type':'application/json; charset=UTF-8','X-Upload-Content-Type':file.type||'application/octet-stream','X-Upload-Content-Length':String(file.size)},body:JSON.stringify(metadata),signal:controller.signal
            });
          } catch (error) {
            if (timedOut) throw new Error(transferLabels.stalled);
            if (controller.signal.aborted) throw new Error(transferLabels.cancelled);
            throw error;
          } finally { clearTimeout(startTimer); }
          const session=init.headers.get('Location');
          if(!session)throw new Error(L.uploadError);
          const created=await uploadBinary(session,file,loaded=>status(file,i,loaded),controller.signal);
          completedWeight+=Math.max(1,file.size);
          completedCount++;
          if(itemAllowed(created)) selectNewItem(created);
          progress(Math.min(99,Math.floor(completedWeight/totalWeight*100)),`${L.uploadProgress} ${completedCount} ${L.uploadCount} ${files.length}`);
        }
        progress(100,L.uploadFinished+': '+completedCount+' '+L.uploadCount+' '+files.length);
      }catch(e) {
        uploadErrorMessage=String(e&&e.message||L.uploadError);
        progress(Math.min(99,Math.floor(completedWeight/totalWeight*100)),`${L.uploadProgress} ${completedCount} ${L.uploadCount} ${files.length}`);
      }finally {
        uploadController=null;state.uploadBusy=false;$cancel.text(L.cancel);$close.prop('disabled',false);
        updateCount();
        // A failed transfer keeps its result and leaves the explorer usable immediately.
        if(!state.closed) {
          if (!uploadErrorMessage) await load(false);
          if(uploadErrorMessage && !state.closed)info(uploadErrorMessage,true);
          else if (!state.closed) info(L.uploadFinished);
        }
      }
    }
    $content.on('dragover', function(e) {
      if(prefs.content==='folders' || config.canUpload !== true)return;
      e.preventDefault();
      e.originalEvent.dataTransfer.dropEffect='copy';
      $(this).addClass('is-drag-over');
    });
    $content.on('dragleave',function(e) {
      if(!this.contains(e.relatedTarget))$(this).removeClass('is-drag-over');
    });
    $content.on('drop',async function(e) {
      if(prefs.content==='folders' || config.canUpload !== true)return;
      e.preventDefault();$(this).removeClass('is-drag-over');
      await uploadFiles(Array.from(e.originalEvent.dataTransfer.files||[]));
    });
    $newFolder.on('click',()=>{
      if(config.canUpload !== true)return;
      if(state.view==='my'&&prefs.rootOnly&&state.folder!=='root') {info(L.rootOnly,true);return;}
      if(state.view==='drives'&&!state.driveId)return;
      if(state.view==='shared'&&state.folder==='root')return;
      showFolderDialog();
    });
    // Restore the previously linked file/folder without modifying the product.
    // Google Drive metadata is accessed read-only via the existing OAuth token.
    async function restoreExistingSelection() {
      if (!prior || state.closed) return switchView('my');
      const seq = ++generation;
      state.controller = new AbortController();
      const signal = state.controller.signal;
      const current = () => !state.closed && seq === generation;
      state.busy=true;info(L.loading);updateCount();
      let warning='';
      try {
        const headers={};
        if (typeof prior.resourceKey === 'string' && /^[A-Za-z0-9_-]+$/.test(prior.resourceKey)) {
          headers['X-Goog-Drive-Resource-Keys']=prior.id+'/'+prior.resourceKey;
        }
        const file=await request('files/'+encodeURIComponent(prior.id),{
          fields:'id,name,mimeType,parents,webViewLink,resourceKey,ownedByMe,driveId,size,modifiedTime,trashed,capabilities(canDownload,canTrash)',
          supportsAllDrives:'true'
        },{headers, signal});
        if (!current()) return;
        if (!file || file.id!==prior.id || file.trashed===true || !itemAllowed(file)) throw new Error(L.existingUnavailable);
        if (!file.resourceKey && prior.resourceKey) file.resourceKey=prior.resourceKey;
        priorFile=file;
        selected.set(file.id,file);
        const parents=Array.isArray(file.parents)?file.parents:[];
        const parentId=parents.length && idValid(parents[0]) ? parents[0] : '';
        if (parentId) {
          // Retrieve the ancestor names to show the actual folder path.
          // Missing parent access does not invalidate the linked item.
          try {
            let rootId=idValid(config.rootId)?config.rootId:'';
            if (!rootId) {
              const root=await request('files/root',{fields:'id'},{signal});
              if (!current()) return;
              if (root && idValid(root.id)) {rootId=root.id;config.rootId=rootId;}
            }
            const trail=[], visited=new Set();
            let cursor=parentId;
            for (let depth=0;depth<30 && idValid(cursor) && cursor!==rootId;depth++) {
              if (!current() || visited.has(cursor)) break;
              visited.add(cursor);
              const folder=await request('files/'+encodeURIComponent(cursor),{fields:'id,name,mimeType,parents',supportsAllDrives:'true'},{signal});
              if (!folder || folder.id!==cursor || folder.mimeType!==FOLDER) break;
              trail.unshift({id:folder.id,name:folder.name||folder.id});
              const upper=Array.isArray(folder.parents) && folder.parents.length?folder.parents[0]:'';
              if (!idValid(upper)) break;
              cursor=upper;
            }
            if (current() && (parentId===rootId || (trail.length && trail[trail.length-1].id===parentId))) {
              state.folder=parentId===rootId?'root':parentId;
              state.crumbs=trail;
            }
          } catch (_) { /* Leave the original download selected if parent metadata is unavailable. */ }
        }
      } catch (_) {
        if (current()) warning=L.existingUnavailable;
      } finally {
        if (current()) {
          state.busy=false;updateCount();
          const nextGeneration = generation + 1;
          await load(false);
          if (warning && !state.closed && nextGeneration === generation) info(warning,true);
        }
      }
    }
    updateCount();
    if (prior) restoreExistingSelection(); else switchView('my');
    return Promise.resolve({close});
  }
  window.DriveDownloadsLiteExplorer={open};
})(window,document,jQuery);
