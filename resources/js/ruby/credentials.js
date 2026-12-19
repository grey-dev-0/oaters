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
            types,
            typeValues,
            toast: {
                color: 'primary',
                content: null
            },
            openCredential: {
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
            // Deactivated members keep their name on the row (F-101).
            let contact = (row.document && row.document.applicant && row.document.applicant.contact) || null;
            return (contact && contact.name) || `<small class="text-muted">${window.locale.common.unassigned}</small>`;
        },
        renderType(row){
            // The blade pushes the types map (id -> {name, key}); the fixed
            // system types color by their stable machine key, tenant-defined
            // types stay neutral (FR-005).
            let type = (window.types && window.types[row.credential_type_id]) || {name: row.credential_type_id, key: null};
            let classes = {visa: 'text-primary', 'civil-id': 'text-info', 'driving-license': 'text-warning', 'educational-certificate': 'text-success'};

            return `<span class="${classes[type.key] || ''}">${this.escapeHtml(type.name)}</span>`;
        },
        renderTitle(row){
            let title = (row.document && row.document.title) || null;
            return title? this.escapeHtml(title) : `<small class="text-muted">${window.locale.common.unassigned}</small>`;
        },
        renderStartsAt(row){
            return row.starts_at? moment(row.starts_at).format('DD/MM/YYYY') : '';
        },
        renderEndsAt(row){
            // An empty end date means the credential never expires (FR-004).
            return row.ends_at? moment(row.ends_at).format('DD/MM/YYYY') : `<small class="text-muted">${window.locale.credentials.never_expires}</small>`;
        },
        renderStatus(row){
            // Statuses derive from the dates (server-side accessors); the
            // expiring flag overrides the current label (FR-004).
            let status = row.expiring? 'expiring' : row.status;
            let classes = {upcoming: 'text-info', current: 'text-success', expiring: 'text-warning', expired: 'text-danger'};
            let label = (window.locale.statuses && window.locale.statuses[status]) || status;

            return `<span class="${classes[status] || ''}">${this.escapeHtml(label)}</span>`;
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
        recordCredential(){
            this.$refs.createCredential.show(() => {
                this.$refs.createCredentialForm.reset();
            });
        },
        editCredential(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            view.openCredential = {
                id: row.id,
                member: (row.document && row.document.applicant && row.document.applicant.contact) || {id: null, name: null}
            };
            view.$nextTick(() => {
                view.$refs.updateCredential.show(() => {
                    // The current member stays selectable even if deactivated;
                    // only new selections restrict to active members (spec edge case).
                    let select = $('#e_credential-member');
                    if(view.openCredential.member.id && !select.find(`option[value="${view.openCredential.member.id}"]`).length)
                        select.append($('<option/>').attr('value', view.openCredential.member.id).text(view.openCredential.member.name));

                    // The file field stays empty on edit - a replacement file
                    // is optional; everything else prefills from the row.
                    view.$refs.updateCredentialForm.reset({
                        contact_id: view.openCredential.member.id? {[view.openCredential.member.id]: view.openCredential.member.name} : {},
                        credential_type_id: row.credential_type_id,
                        title: (row.document && row.document.title) || null,
                        starts_at: row.starts_at,
                        ends_at: row.ends_at
                    });
                });
            });
        },
        deleteCredential(e){
            let view = this;
            let row = view.dataTable.row($(e.target).closest('tr')).data();
            bootbox.confirm(view.locale.credentials.confirm_delete, result => {
                if(!result)
                    return;
                view.runAction('/credentials/delete', {id: row.id});
            });
        },
        downloadCredential(e){
            let row = this.dataTable.row($(e.target).closest('tr')).data();

            // The scoped feed only carries download URLs within the viewer's
            // tier (FR-010); the existing document route serves the file.
            if(row.document && row.document.download_url)
                window.location = row.document.download_url;
        },
        runAction(url, data){
            let view = this;
            $.post(`${baseUrl}${url}`, data).then(response => {
                view.toast = {color: 'success', content: response.message};
                view.dataTable.draw();
                view.$nextTick(() => view.$refs.toast.show());
            }).catch(response => {
                // 422s (missing record, inactive member, races) surface as a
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
                    downloadCredential: view.downloadCredential,
                    editCredential: view.editCredential,
                    deleteCredential: view.deleteCredential
                }});
            });
        }
    },
    computed: {
        dataTable(){
            return this.$refs.credentialsTable.dataTable;
        }
    }
}), bundles = [Datatable, Form], components = {Modal: 'modal'};

app.config.globalProperties.$appInstance = app;
common.load(app);
common.loadBundles(app, bundles);
common.loadComponents(app, components);
app.mount('#app');
