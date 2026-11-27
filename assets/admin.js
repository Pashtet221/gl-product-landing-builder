(function($){
    let blocks = [];
    let mode = 'product';
    let templates = window.GL_PLB && GL_PLB.templates ? GL_PLB.templates : [];

    const defaults = {
        id: '', name: 'Новый блок', enabled: 1, layout: 'media_text', style: 'light', items_style: 'cards', media_position: 'left', media_type: 'image',
        title: '', text: '', image_id: 0, image_url: '', video_url: '', items: []
    };

    function uid(){ return 'block-' + Date.now() + '-' + Math.floor(Math.random()*9999); }
    function escapeHtml(str){ return $('<div/>').text(str || '').html(); }
    function absint(v){ return parseInt(v || 0, 10) || 0; }

    function readInitial(){
        const $root = $('#gl-plb-builder');
        if (!$root.length) return;
        mode = $root.data('mode') || 'product';
        const val = $('#gl-plb-json').val();
        try { blocks = val ? JSON.parse(val) : []; } catch(e){ blocks = []; }
        const dataTemplates = $root.attr('data-templates');
        if (dataTemplates) {
            try { templates = JSON.parse(dataTemplates); } catch(e){}
        }
        blocks = blocks.map(normalizeBlock);
    }

    function normalizeBlock(block){
        const b = $.extend(true, {}, defaults, block || {});
        if (!b.id) b.id = uid();
        b.image_id = absint(b.image_id);
        b.image_url = b.image_url || '';
        if (!Array.isArray(b.items)) b.items = [];
        b.items = b.items.map(function(item){
            item = item || {};
            return {
                text: item.text || '',
                icon_image_id: absint(item.icon_image_id),
                icon_image_url: item.icon_image_url || ''
            };
        });
        return b;
    }

    function sync(){
        $('#gl-plb-json').val(JSON.stringify(blocks));
    }

    function editorId(i){
        return 'gl-plb-editor-' + i;
    }

    function getEditorContent($card){
        const id = $card.find('.gl-plb-text').attr('id');
        if (id && window.tinymce) {
            const editor = tinymce.get(id);
            if (editor && !editor.isHidden()) return editor.getContent();
        }
        return $card.find('.gl-plb-text').val() || '';
    }

    function syncEditorsToBlocks(){
        $('.gl-plb-card').each(function(){
            const $card = $(this);
            const i = +$card.data('index');
            if (blocks[i]) blocks[i].text = getEditorContent($card);
        });
        sync();
    }

    function removeEditors(){
        if (!window.wp || !wp.editor || typeof wp.editor.remove !== 'function') return;
        $('.gl-plb-text[id]').each(function(){
            try { wp.editor.remove(this.id); } catch(e) {}
        });
    }

    function initEditors(){
        if (!window.wp || !wp.editor || typeof wp.editor.initialize !== 'function') return;

        $('.gl-plb-text[id]').each(function(){
            const id = this.id;
            const $textarea = $(this);
            const i = +$textarea.closest('.gl-plb-card').data('index');

            wp.editor.initialize(id, {
                tinymce: {
                    wpautop: true,
                    block_formats: 'Основной текст=p;Подзаголовок=h3;Заголовок=h2',
                    toolbar1: 'formatselect,bold,italic,underline,link,unlink,bullist,numlist,blockquote,hr',
                    toolbar2: '',
                    setup: function(editor){
                        editor.on('change keyup input undo redo', function(){
                            if (!blocks[i]) return;
                            blocks[i].text = editor.getContent();
                            sync();
                        });
                    }
                },
                quicktags: false,
                mediaButtons: false
            });
        });
    }

    function render(){
        const $root = $('#gl-plb-builder');
        if (!$root.length) return;
        // IMPORTANT: do not sync editor contents here. Structural actions (move/remove/duplicate)
        // may already have changed the blocks array while the DOM still contains the old indexes.
        // Syncing at this point would write text from the old card index into a different block.
        removeEditors();
        let html = '<div class="gl-plb-toolbar">';
        html += '<button type="button" class="button button-primary gl-plb-add-empty">+ Добавить пустой блок</button>';
        if (mode === 'product' && templates.length) {
            html += '<select class="gl-plb-template-select"><option value="">Вставить шаблон...</option>';
            templates.forEach((t, i) => html += '<option value="'+i+'">'+escapeHtml(t.name || t.title || ('Шаблон '+(i+1)))+'</option>');
            html += '</select><button type="button" class="button gl-plb-add-template">Вставить</button>';
        }
        html += '</div>';
        html += '<div class="gl-plb-list">';
        blocks.forEach((b, i) => html += blockHtml(b, i));
        html += '</div>';
        $root.html(html);
        sync();
        setTimeout(initEditors, 0);
    }

    function imagePreview(id, url, emptyText){
        id = absint(id);
        if (url) {
            return '<div class="gl-plb-upload-preview"><img src="'+escapeHtml(url)+'" alt=""></div>';
        }
        if (id) {
            return '<div class="gl-plb-upload-preview"><span>ID '+id+'</span></div>';
        }
        return '<div class="gl-plb-upload-preview is-empty"><span>'+emptyText+'</span></div>';
    }

    function blockHtml(b, i){
        let items = '';
        b.items.forEach((it, n) => {
            items += '<div class="gl-plb-repeat-item" data-item="'+n+'">';
            items += '<div class="gl-plb-item-main"><label>Текст пункта</label><input type="text" class="widefat gl-plb-item-text" value="'+escapeHtml(it.text)+'" placeholder="Например: Доставка за 1 день"></div>';
            items += '<div class="gl-plb-item-icon-field">';
            items += '<input type="hidden" class="gl-plb-item-icon-image-id" value="'+absint(it.icon_image_id)+'">';
            items += '<input type="hidden" class="gl-plb-item-icon-image-url" value="'+escapeHtml(it.icon_image_url || '')+'">';
            items += imagePreview(it.icon_image_id, it.icon_image_url, 'Нет иконки');
            items += '<div><label>Иконка пункта</label><div class="gl-plb-item-icon-actions"><button type="button" class="button gl-plb-pick-item-icon">Выбрать</button><button type="button" class="button gl-plb-clear-item-icon">Очистить</button></div></div>';
            items += '</div>';
            items += '<button type="button" class="button-link-delete gl-plb-item-remove">Удалить</button>';
            items += '</div>';
        });

        return '<div class="gl-plb-card '+(!b.enabled?'is-disabled':'')+'" data-index="'+i+'">'
            + '<div class="gl-plb-card-head"><span class="dashicons dashicons-move"></span><strong>'+(mode==='templates'?'Шаблон':'Блок')+': '+escapeHtml(b.name || b.title || 'Без названия')+'</strong>'
            + '<div class="gl-plb-actions"><button type="button" class="button gl-plb-up">↑</button><button type="button" class="button gl-plb-down">↓</button><button type="button" class="button gl-plb-duplicate">Дублировать</button><button type="button" class="button-link-delete gl-plb-remove">Удалить</button></div></div>'
            + '<div class="gl-plb-grid">'
            + field('Название блока', '<input type="text" class="widefat gl-plb-name" value="'+escapeHtml(b.name)+'">')
            + field('Включен', '<label><input type="checkbox" class="gl-plb-enabled" '+(b.enabled?'checked':'')+'> Показывать блок</label>')
            + field('Тип блока', '<select class="widefat gl-plb-layout">'+option('media_text','Инфоблок: картинка/видео + текст',b.layout)+option('features_media','Блок здоровья: список/иконки + медиа',b.layout)+option('text_only','Только текст',b.layout)+option('features_only','Только пункты/иконки',b.layout)+'</select>')
            + field('Стиль', '<select class="widefat gl-plb-style">'+option('light','Светлый',b.style)+option('soft','Мягкий серый',b.style)+option('accent','Зелёный акцент',b.style)+option('dark','Тёмный',b.style)+'</select>')
            + field('Вид списка', '<select class="widefat gl-plb-items-style">'+option('cards','С плашками',b.items_style)+option('plain','Без плашек',b.items_style)+'</select>')
            + field('Медиа', '<select class="widefat gl-plb-media-type">'+option('image','Картинка',b.media_type)+option('video','Видео',b.media_type)+option('none','Нет',b.media_type)+'</select>')
            + field('Положение медиа', '<select class="widefat gl-plb-media-position">'+option('left','Слева',b.media_position)+option('right','Справа',b.media_position)+option('top','Сверху',b.media_position)+option('bottom','Снизу',b.media_position)+'</select>')
            + field('Заголовок', '<input type="text" class="widefat gl-plb-title" value="'+escapeHtml(b.title)+'">')
            + field('Видео URL', '<input type="url" class="widefat gl-plb-video-url" value="'+escapeHtml(b.video_url)+'" placeholder="https://www.youtube.com/watch?v=...">')
            + '</div>'
            + '<div class="gl-plb-full gl-plb-editor-field"><span>Текст</span><textarea id="'+editorId(i)+'" class="widefat gl-plb-text" rows="7">'+escapeHtml(b.text)+'</textarea></div>'
            + '<div class="gl-plb-media-row"><div class="gl-plb-image-preview-wrap">'
            + imagePreview(b.image_id, b.image_url, 'Нет картинки')
            + '<div><button type="button" class="button gl-plb-pick-image">Выбрать картинку</button> <button type="button" class="button gl-plb-clear-image">Очистить</button></div></div></div>'
            + '<div class="gl-plb-repeater"><div class="gl-plb-repeat-head"><strong>Пункты / преимущества</strong><button type="button" class="button gl-plb-add-item">+ Добавить пункт</button></div><div class="gl-plb-repeat-list">'+items+'</div></div>'
            + '</div>';
    }

    function option(value, label, current){ return '<option value="'+value+'" '+(value===(current||'')?'selected':'')+'>'+label+'</option>'; }
    function field(label, control){ return '<label class="gl-plb-field"><span>'+label+'</span>'+control+'</label>'; }

    function updateFromCard($card){
        const i = +$card.data('index');
        if (!blocks[i]) return;
        const b = blocks[i];
        b.name = $card.find('.gl-plb-name').val();
        b.enabled = $card.find('.gl-plb-enabled').is(':checked') ? 1 : 0;
        b.layout = $card.find('.gl-plb-layout').val();
        b.style = $card.find('.gl-plb-style').val();
        b.items_style = $card.find('.gl-plb-items-style').val() || 'cards';
        b.media_type = $card.find('.gl-plb-media-type').val();
        b.media_position = $card.find('.gl-plb-media-position').val();
        b.title = $card.find('.gl-plb-title').val();
        b.text = getEditorContent($card);
        b.video_url = $card.find('.gl-plb-video-url').val();
        b.items = [];
        $card.find('.gl-plb-repeat-item').each(function(){
            b.items.push({
                text: $(this).find('.gl-plb-item-text').val(),
                icon_image_id: absint($(this).find('.gl-plb-item-icon-image-id').val()),
                icon_image_url: $(this).find('.gl-plb-item-icon-image-url').val() || ''
            });
        });
        sync();
    }

    function pickImage(callback){
        const frame = wp.media({ title:'Выберите изображение', multiple:false, library:{type:'image'}, button:{text:'Использовать'} });
        frame.on('select', function(){ const att = frame.state().get('selection').first().toJSON(); callback(att); });
        frame.open();
    }

    $(document).on('input change', '.gl-plb-card input, .gl-plb-card textarea, .gl-plb-card select', function(){ updateFromCard($(this).closest('.gl-plb-card')); });
    $(document).on('submit', '.gl-plb-admin-wrap form, #post', function(){ syncEditorsToBlocks(); });
    // Before every structural mutation, persist the current DOM/editor state while
    // DOM indexes still match the blocks array. This prevents text from being reassigned
    // to neighbouring blocks after move/remove/duplicate operations.
    function beforeStructureChange(){
        syncEditorsToBlocks();
    }

    $(document).on('click', '.gl-plb-add-empty', function(){ beforeStructureChange(); blocks.push(normalizeBlock({id: uid(), enabled:1, name:'Новый блок'})); render(); });
    $(document).on('click', '.gl-plb-add-template', function(){
        const i = $('.gl-plb-template-select').val(); if (i === '') return;
        beforeStructureChange();
        const b = normalizeBlock($.extend(true, {}, templates[i])); b.id = uid(); blocks.push(b); render();
    });
    $(document).on('click', '.gl-plb-remove', function(){ beforeStructureChange(); blocks.splice(+$(this).closest('.gl-plb-card').data('index'), 1); render(); });
    $(document).on('click', '.gl-plb-duplicate', function(){ beforeStructureChange(); const i=+$(this).closest('.gl-plb-card').data('index'); const b=normalizeBlock($.extend(true, {}, blocks[i])); b.id=uid(); b.name += ' копия'; blocks.splice(i+1,0,b); render(); });
    $(document).on('click', '.gl-plb-up', function(){ const i=+$(this).closest('.gl-plb-card').data('index'); if(i<=0)return; beforeStructureChange(); [blocks[i-1],blocks[i]]=[blocks[i],blocks[i-1]]; render(); });
    $(document).on('click', '.gl-plb-down', function(){ const i=+$(this).closest('.gl-plb-card').data('index'); if(i>=blocks.length-1)return; beforeStructureChange(); [blocks[i+1],blocks[i]]=[blocks[i],blocks[i+1]]; render(); });
    $(document).on('click', '.gl-plb-add-item', function(){ const i=+$(this).closest('.gl-plb-card').data('index'); updateFromCard($(this).closest('.gl-plb-card')); blocks[i].items.push({text:'',icon_image_id:0,icon_image_url:''}); render(); });
    $(document).on('click', '.gl-plb-item-remove', function(){ const $c=$(this).closest('.gl-plb-card'); const i=+$c.data('index'); const n=+$(this).closest('.gl-plb-repeat-item').data('item'); updateFromCard($c); blocks[i].items.splice(n,1); render(); });
    $(document).on('click', '.gl-plb-clear-image', function(){ const $c=$(this).closest('.gl-plb-card'); const i=+$c.data('index'); updateFromCard($c); blocks[i].image_id=0; blocks[i].image_url=''; render(); });
    $(document).on('click', '.gl-plb-pick-image', function(e){
        e.preventDefault(); const $c=$(this).closest('.gl-plb-card'); const i=+$c.data('index'); updateFromCard($c);
        pickImage(function(att){ blocks[i].image_id = att.id; blocks[i].image_url = (att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url); render(); });
    });
    $(document).on('click', '.gl-plb-pick-item-icon', function(e){
        e.preventDefault();
        const $card = $(this).closest('.gl-plb-card');
        const i = +$card.data('index');
        const n = +$(this).closest('.gl-plb-repeat-item').data('item');
        updateFromCard($card);
        pickImage(function(att){
            blocks[i].items[n].icon_image_id = att.id;
            blocks[i].items[n].icon_image_url = (att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url);
            render();
        });
    });
    $(document).on('click', '.gl-plb-clear-item-icon', function(){
        const $card = $(this).closest('.gl-plb-card');
        const i = +$card.data('index');
        const n = +$(this).closest('.gl-plb-repeat-item').data('item');
        updateFromCard($card);
        blocks[i].items[n].icon_image_id = 0;
        blocks[i].items[n].icon_image_url = '';
        render();
    });

    $(function(){ readInitial(); render(); });
})(jQuery);
