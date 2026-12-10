import {createApp} from "vue";
import common, {jQuery as $, bootbox, renderVueTemplate} from "../common.js";
import Datatable from "../../components/datatable";
import Form from "../../components/form";
import select2 from 'select2';
import 'select2/dist/css/select2.min.css';
import 'select2-theme-bootstrap4/dist/select2-bootstrap.min.css';
import 'daterangepicker';
import 'daterangepicker/daterangepicker.css';
import moment from 'moment';

select2();

let app = createApp({
    data(){
        return {
            locale,
            toast: {
                color: 'primary',
                content: null
            },
            viewerId: (window.viewer && window.viewer.id) || null,
            activeForm: null,
            openLeave: {
                id: null,
                member: {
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
        renderMember(row){
            return (row.contact && row.contact.name) || `<small class="text-muted">${window.locale.common.unassigned}</small>`;
        },
        renderType(row){
            let classes = {sick: 'text-danger', casual: 'text-warning', annual: 'text-primary'};
            let label = (window.locale.types && window.locale.types[row.type]) || row.type;

            return `<span class="${classes[row.type] || ''}">${this.escapeHtml(label)}</span>`;
        },
        renderStatus(row){
            let status = row.status === null? 'pending' : (row.status? 'approved' : 'rejected');
            let classes = {pending: 'text-warning', approved: 'text-success', rejected: 'text-danger'};
            let label = (window.locale.statuses && window.locale.statuses[status]) || status;

            return `<span class="${classes[status] || ''}">${this.escapeHtml(label)}</span>`;
        },
        renderStartsAt(row){
            return row.starts_at? moment(row.starts_at).format('DD/MM/YYYY') : '';
        },
        renderEndsAt(row){
            return row.ends_at? moment(row.ends_at).format('DD/MM/YYYY') : '';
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
        requestLeave(){
            this.activeForm = 'requestLeaveModalForm';
            this.$refs.requestLeaveModal.show(() => {
                this.$refs.requestLeaveModalForm.reset();
            });
        },
        recordLeave(){
            this.activeForm = 'createLeaveForm';
            this.$refs.createLeave.show(() => {
                this.$refs.createLeaveForm.reset();
            });
        },
        editLeave(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            view.openLeave = {
                id: row.id,
                member: row.contact ?? {id: null, name: null}
            };
            view.$nextTick(() => {
                view.$refs.updateLeave.show(() => {
                    // The current member stays selectable even if deactivated;
                    // only new selections restrict to active members (spec edge case).
                    let select = $('#e_leave-member');
                    if(view.openLeave.member.id && !select.find(`option[value="${view.openLeave.member.id}"]`).length)
                        select.append($('<option/>').attr('value', view.openLeave.member.id).text(view.openLeave.member.name));

                    view.$refs.updateLeaveForm.reset({
                        contact_id: view.openLeave.member.id? {[view.openLeave.member.id]: view.openLeave.member.name} : {},
                        type: row.type,
                        starts_at: row.starts_at,
                        ends_at: row.ends_at
                    });
                });
            });
        },
        withdrawLeave(e){
            let row = this.dataTable.row($(e.target).closest('tr')).data();

            // Single action, no confirmation - a withdrawn request is simply
            // re-requestable (FR-019).
            this.runAction('/leaves/withdraw', {id: row.id});
        },
        approveLeave(e){
            let row = this.dataTable.row($(e.target).closest('tr')).data();

            this.runAction('/leaves/approve', {id: row.id});
        },
        rejectLeave(e){
            let row = this.dataTable.row($(e.target).closest('tr')).data();

            this.runAction('/leaves/reject', {id: row.id});
        },
        deleteLeave(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            bootbox.confirm(view.locale.leaves.confirm_delete, result => {
                if(!result)
                    return;
                view.runAction('/leaves/delete', {id: row.id});
            });
        },
        runAction(url, data){
            let view = this;
            $.post(`${baseUrl}${url}`, data).then(response => {
                view.toast = {color: 'success', content: response.message};
                view.dataTable.draw();
                view.$nextTick(() => view.$refs.toast.show());
            }).catch(response => {
                // 422s (already decided, foreign or decided withdrawal, races)
                // surface as a danger toast carrying the localized message.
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
                    approveLeave: view.approveLeave,
                    rejectLeave: view.rejectLeave,
                    editLeave: view.editLeave,
                    deleteLeave: view.deleteLeave,
                    withdrawLeave: view.withdrawLeave
                }});

                let row = view.dataTable.row(host.closest('tr')).data();
                if(!row)
                    return;

                // Withdraw: only the viewer's own undecided requests (FR-019).
                host.find('.withdraw').toggle(row.contact_id === view.viewerId && row.status === null);
                // Approve/reject: single actions, hidden when already decided that way (FR-008).
                host.find('.approve').toggle(row.status !== 1);
                host.find('.reject').toggle(row.status !== 0);
            });
        }
    },
    computed: {
        dataTable(){
            return this.$refs.leavesTable.dataTable;
        }
    }
}), bundles = [Datatable, Form], components = {Modal: 'modal'};

app.config.globalProperties.$appInstance = app;
common.load(app);
common.loadBundles(app, bundles);
common.loadComponents(app, components);
app.mount('#app');
