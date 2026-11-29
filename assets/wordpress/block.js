(() => {
    'use strict';
    if (!window.wp || !wp.blocks || !wp.element || !wp.components || !wp.blockEditor) return;
    const h = wp.element.createElement;
    const configs = window.ddpwLibraryBlocks || {};
    Object.values(configs).forEach(config => {
        const t = s => (config.strings || {})[s] || s;
        const name = 'ddpw/' + config.edition + '-library';
        if (wp.blocks.getBlockType(name)) return;
        const libraries = config.libraries || {};
        const pro = config.edition === 'pro';
        const preview = library => {
            if (!library.enabled) return h('p', {className: 'ddpw-editor-warning', role: 'status'}, t('Library is disabled.'));
            if (library.protected) return h('p', {className: 'ddpw-editor-warning', role: 'status'}, t('Protected library — access rules apply on the published page.'));
            const rows = Array.isArray(library.items) ? library.items : [];
            return h('div', {className: 'ddpw-editor-preview', style: {'--ddpw-preview-accent': library.color}},
                h('strong', {className: 'ddpw-editor-preview-title'}, library.name),
                library.showFilter && rows.length > 0 ? h('div', {className: 'ddpw-editor-preview-filter', 'aria-hidden': true}, t('Filter files')) : null,
                h('div', {className: 'ddpw-editor-preview-files is-' + (library.layout === 'grid' ? 'grid' : 'list')},
                    rows.map((item, index) => h('div', {className: 'ddpw-editor-preview-item', key: index},
                        h('span', {className: 'ddpw-editor-preview-icon' + (item.folder ? ' is-folder' : ''), 'aria-hidden': true}),
                        h('span', {className: 'ddpw-editor-preview-name'}, h('strong', null, item.name), h('small', null, t(item.folder ? 'Folder' : 'File'))),
                        h('span', {className: 'ddpw-editor-preview-button', 'aria-hidden': true}, item.folder ? t('Open folder') : library.label)
                    ))
                ),
                !rows.length ? h('p', {className: 'ddpw-block-note'}, t('No files found.')) : null,
                library.remaining > 0 ? h('p', {className: 'ddpw-block-note'}, t('%d more items').replace('%d', String(library.remaining))) : null,
                h('p', {className: 'ddpw-block-note'}, t('Preview — download buttons are inactive in the editor.'))
            );
        };
        wp.blocks.registerBlockType(name, {
            apiVersion: config.apiVersion,
            title: config.title,
            icon: 'cloud',
            category: 'widgets',
            supports: config.supports,
            attributes: {id: {type: 'number', default: 0}, ...(pro ? {source: {type: 'string', default: 'manual'}} : {})},
            edit: ({attributes, setAttributes}) => {
                const props = wp.blockEditor.useBlockProps({className: 'ddpw-editor-block'});
                const selected = String(attributes.id || 0);
                const current = Object.prototype.hasOwnProperty.call(libraries, selected) ? libraries[selected] : null;
                const options = [{label: t('Select a library'), value: '0'}];
                Object.entries(libraries).forEach(([id, library]) => options.push({
                    label: library.name + (library.enabled ? '' : ' — ' + t('Library is disabled.')),
                    value: id,
                    disabled: !library.enabled && id !== selected
                }));
                if (selected !== '0' && !current) options.push({label: t('Library #%d').replace('%d', selected), value: selected});
                const auto = pro && attributes.source === 'auto';
                const source = pro ? h(wp.components.SelectControl, {
                    label: t('Library source'), value: auto ? 'auto' : 'manual',
                    options: [{label: t('Manual — Select library'), value: 'manual'}, {label: t('Automatic — Current post'), value: 'auto'}],
                    onChange: value => setAttributes({source: value === 'auto' ? 'auto' : 'manual'})
                }) : null;
                return h('div', props, h(wp.components.Placeholder, {icon: 'cloud', label: config.title},
                    source,
                    auto ? h('p', {className: 'ddpw-block-note'}, t('Displays all enabled libraries assigned to the current post.')) : h(wp.components.SelectControl, {
                        label: t('File library'), value: selected, options,
                        onChange: value => { const id = Number(value); if (Number.isSafeInteger(id) && id >= 0) setAttributes({id}); }
                    }),
                    !auto && current ? preview(current) : null,
                    !auto && selected !== '0' && !current ? h('p', {className: 'ddpw-editor-warning', role: 'status'}, t('Library unavailable or inaccessible.')) : null,
                    !auto && selected === '0' && !Object.keys(libraries).length ? h('p', {className: 'ddpw-block-note'}, t('No libraries available.')) : null,
                    h('p', {className: 'ddpw-block-note'}, config.note)
                ));
            },
            save: () => null
        });
    });
})();
