import {createApp} from "vue";
import common, {jQuery as $, bootbox, renderVueTemplate} from "../common.js";
import Datatable from "../../components/datatable";
import Form from "../../components/form";

let app = createApp({
    data(){
        return {
            locale,
            toast: {
                color: 'primary',
                content: null
            },
            openComponent: {
                id: null,
                title: null
            }
        };
    },
    methods: {
        escapeHtml(text){
            return String(text ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
        },
        renderType(row){
            // The three schema classes render as localized, colored labels
            // (FR-004) - the leaves types pattern.
            let classes = {basic: 'text-primary', allowance: 'text-info', incentive: 'text-success'};
            let label = (window.locale.types && window.locale.types[row.type]) || row.type;

            return `<span class="${classes[row.type] || ''}">${this.escapeHtml(label)}</span>`;
        },
        submit(modal){
            this.$refs[modal + 'Form'].submit().then(response => {
                this.$refs[modal].hide();
                this.toast = {
                    color: 'success',
                    content: response.message
                };
                this.dataTable.draw();
                this.$nextTick(() => this.$refs.toast.show());
            });
        },
        recordComponent(){
            this.$refs.createComponent.show(() => {
                this.$refs.createComponentForm.reset();
            });
        },
        editComponent(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            view.openComponent = {
                id: row.id,
                title: (row.translations && row.translations[0] && row.translations[0].title) || null
            };
            view.$nextTick(() => {
                view.$refs.updateComponent.show(() => {
                    // Both language titles come from the fetch endpoint -
                    // never guessed from the session locale (research.md).
                    $.get(`${window.baseUrl}/components/${view.openComponent.id}`).then(response => {
                        view.$refs.updateComponentForm.reset({
                            type: response.type,
                            'en[title]': response.title_en,
                            'ar[title]': response.title_ar
                        });
                    });
                });
            });
        },
        deleteComponent(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            bootbox.confirm(view.locale.components.confirm_delete, result => {
                if(!result)
                    return;
                view.runAction('/components/delete', {id: row.id});
            });
        },
        runAction(url, data){
            let view = this;
            $.post(`${baseUrl}${url}`, data).then(response => {
                view.toast = {color: 'success', content: response.message};
                view.dataTable.draw();
                view.$nextTick(() => view.$refs.toast.show());
            }).catch(response => {
                // 422s (in use, duplicate, missing record) surface as a
                // danger toast carrying the localized message.
                view.toast = {color: 'danger', content: view.actionError(response)};
                view.$nextTick(() => view.$refs.toast.show());
            });
        },
        actionError(response){
            let json = response.responseJSON || {}, errors = Object.values(json.errors || {});

            return (errors[0] && errors[0][0]) || json.message || 'Error';
        },
        renderActions(){
            let view = this, appInstance = this.$appInstance;
            $('[vue-template]').each(function(){
                let host = $(this).parent();
                renderVueTemplate(this, appInstance, {methods: {
                    editComponent: view.editComponent,
                    deleteComponent: view.deleteComponent
                }});
            });
        }
    },
    computed: {
        dataTable(){
            return this.$refs.componentsTable.dataTable;
        }
    }
}), bundles = [Datatable, Form], components = {Modal: 'modal'};

app.config.globalProperties.$appInstance = app;
common.load(app);
common.loadBundles(app, bundles);
common.loadComponents(app, components);
app.mount('#app');
