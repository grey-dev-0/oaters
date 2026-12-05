import {createApp} from "vue";
import common, {jQuery as $, bootbox, renderVueTemplate} from "../common.js";
import Datatable from "../../components/datatable";
import Form from "../../components/form";
import select2 from 'select2';
import 'select2/dist/css/select2.min.css';
import 'select2-theme-bootstrap4/dist/select2-bootstrap.min.css';
import moment from 'moment';

select2();

// Long record content renders elided with a see-more/see-less toggle (FR-002).
const CONTENT_LIMIT = 120;

let app = createApp({
    data(){
        return {
            locale,
            toast: {
                color: 'primary',
                content: null
            },
            activeForm: null,
            openNotice: {
                id: null,
                recipient: {
                    id: null,
                    name: null
                }
            }
        };
    },
    methods: {
        escapeHtml(text){
            return String(text ?? '').replace(/[&<>"']/g, ch => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[ch]));
        },
        renderRecipient(row){
            return (row.recipient && row.recipient.name) || `<small class="text-muted">${window.locale.common.unassigned}</small>`;
        },
        renderType(row){
            let classes = {notice: 'text-primary', warning: 'text-warning', termination: 'text-danger'};
            let label = (window.locale.types && window.locale.types[row.type]) || row.type;

            return `<span class="${classes[row.type] || ''}">${this.escapeHtml(label)}</span>`;
        },
        renderContent(row){
            let content = this.escapeHtml(row.content);
            if(content.length <= CONTENT_LIMIT)
                return content;

            return `<span class="notice-full d-none">${content}</span>` +
                `<span class="notice-truncated">${content.slice(0, CONTENT_LIMIT)}… </span>` +
                `<a href="#" class="notice-toggle see-more">${window.locale.notices.see_more}</a>`;
        },
        renderPayment(row){
            // Eloquent serializes the relation under its snake_case name.
            let paidAt = row.payroll_payment && row.payroll_payment.paid_at;

            return paidAt? moment(paidAt).format('DD/MM/YYYY h:mm:ss A') : '';
        },
        error(field){
            let form = this.activeForm && this.$refs[this.activeForm];
            return form && form.validation[field] && form.validation[field][0] || null;
        },
        submit(modal){
            this.activeForm = modal + 'Form';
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
        addNotice(){
            this.activeForm = 'createNoticeForm';
            this.$refs.createNotice.show(() => {
                this.$refs.createNoticeForm.reset();
            });
        },
        editNotice(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            view.openNotice = {
                id: row.id,
                recipient: row.recipient ?? {id: null, name: null}
            };
            view.$nextTick(() => {
                view.$refs.updateNotice.show(() => {
                    // The current recipient stays selectable even if deactivated;
                    // only new selections restrict to active members (spec edge case).
                    let select = $('#e_notice-recipient');
                    if(view.openNotice.recipient.id && !select.find(`option[value="${view.openNotice.recipient.id}"]`).length)
                        select.append($('<option/>').attr('value', view.openNotice.recipient.id).text(view.openNotice.recipient.name));

                    view.$refs.updateNoticeForm.reset({
                        contact_id: view.openNotice.recipient.id? {[view.openNotice.recipient.id]: view.openNotice.recipient.name} : {},
                        type: row.type
                    });
                    $('#e_notice-content').val(row.content);
                });
            });
        },
        deleteNotice(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            bootbox.confirm(view.locale.notices.confirm_delete, result => {
                if(!result)
                    return;
                $.post(`${baseUrl}/notices/delete`, {id: row.id}).then(response => {
                    view.toast = {color: 'success', content: response.message};
                    view.dataTable.draw();
                    view.$nextTick(() => view.$refs.toast.show());
                });
            });
        },
        renderActions(){
            let view = this, appInstance = this.$appInstance;
            $('[vue-template]').each(function(){
                renderVueTemplate(this, appInstance, {methods: {editNotice: view.editNotice, deleteNotice: view.deleteNotice}});
            });
        }
    },
    mounted(){
        // Delegated see-more/see-less toggle for elided content cells. Bound on
        // the document: DataTables creates its wrapper only after initialization
        // (and scrollX clones the table body), so any table-scoped binding
        // would either miss it or lose the clone. The bundle is page-scoped,
        // making this effectively notices-page-only.
        $(document).on('click', '.notice-toggle', function(e){
            e.preventDefault();
            let link = $(this), cell = link.closest('td');
            let expanding = link.hasClass('see-more');
            cell.find('.notice-full').toggleClass('d-none', !expanding);
            cell.find('.notice-truncated').toggleClass('d-none', expanding);
            link.toggleClass('see-more', !expanding).toggleClass('see-less', expanding);
            link.text(expanding? window.locale.notices.see_less : window.locale.notices.see_more);
        });
    },
    computed: {
        dataTable(){
            return this.$refs.noticesTable.dataTable;
        }
    }
}), bundles = [Datatable, Form], components = {Modal: 'modal'};

app.config.globalProperties.$appInstance = app;
common.load(app);
common.loadBundles(app, bundles);
common.loadComponents(app, components);
app.mount('#app');
