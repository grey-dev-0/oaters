@extends('ruby::master')

@section('title')
    <title>OATERS: {{trans('ruby::words.credentials')}}</title>
@stop

@section('content')
    <div class="row">
        <breadcrumb>
            <bc-item url="{{url('r')}}">Ruby</bc-item>
            <bc-item active>{{trans('ruby::words.credentials')}}</bc-item>
        </breadcrumb>
    </div>

    <div class="row">
        <div class="col">
            <alert id="toast" ref="toast" :color="toast.color" :content="toast.content"></alert>

            <card title="{{trans('ruby::words.credentials')}}" color="teal-2">
                <template #toolbar>
                    @can('manage-credentials')
                        <div class="btn btn-sm btn-teal-2 text-white mr-1" title="{{trans('ruby::credentials.record')}}" @click="recordCredential"><i class="fa fas fa-plus align-middle"></i></div>
                    @endcan
                </template>

                <vue-datafilter :cols="4" datatable-ref="credentialsTable">
                    <dt-filter name="document.applicant.contact.name" type="text" label="{{trans('ruby::credentials.member')}}"></dt-filter>
                    <dt-filter name="credential_type_id" type="select" :values="typeValues" label="{{__('common::words.type')}}"></dt-filter>
                    <dt-filter name="status" type="select" :values="{upcoming: '{{__('ruby::credentials.statuses.upcoming')}}', current: '{{__('ruby::credentials.statuses.current')}}', expiring: '{{__('ruby::credentials.statuses.expiring')}}', expired: '{{__('ruby::credentials.statuses.expired')}}'}" label="{{__('ruby::credentials.status')}}"></dt-filter>
                    <dt-filter name="r_credentials.starts_at" type="date" label="{{trans('ruby::credentials.starts_at')}}"></dt-filter>
                </vue-datafilter>

                <vue-datatable datatable-id="credentials-table" ref="credentialsTable" :sort="[[3, 'desc']]" :ajax-complete="renderActions">
                    <dt-column name="document.applicant.contact.name" :data="renderMember">{{trans('ruby::credentials.member')}}</dt-column>
                    <dt-column name="credential_type_id" :data="renderType">{{trans('common::words.type')}}</dt-column>
                    <dt-column name="document.title" :data="renderTitle">{{trans('ruby::credentials.document')}}</dt-column>
                    <dt-column name="r_credentials.starts_at" :data="renderStartsAt" :searchable="false">{{trans('ruby::credentials.starts_at')}}</dt-column>
                    <dt-column name="r_credentials.ends_at" :data="renderEndsAt" :searchable="false">{{trans('ruby::credentials.ends_at')}}</dt-column>
                    <dt-column name="status" :data="renderStatus" :orderable="false" :searchable="false">{{trans('ruby::credentials.status')}}</dt-column>
                    <dt-column :orderable="false" :searchable="false" class-name="nowrap" name="actions" data="actions">{{trans('common::words.actions')}}</dt-column>
                </vue-datatable>
            </card>
        </div>
    </div>

    @can('manage-credentials')
        <x-ruby::modals.credential-form id="create-credential" ref="createCredential" color="teal-2" :title="trans('ruby::credentials.record_title')" :members="$members" :types="$types"/>
        <x-ruby::modals.credential-form id="update-credential" ref="updateCredential" color="teal-2" :title="trans('ruby::credentials.edit_title')" :members="$members" :types="$types" edit/>
    @endcan
@endsection

@push('scripts')
    <script>
        @php
            $locale = [
                'common' => \Arr::only(trans('common::words'), 'unassigned'),
                'credentials' => \Arr::only(trans('ruby::credentials'), ['never_expires', 'confirm_delete']),
                'statuses' => trans('ruby::credentials.statuses')
            ];
        @endphp
        viewer = @json(['id' => auth()->user()->contact?->id]);
        typeValues = @json($types->pluck('name', 'id'));
        types = @json($types->mapWithKeys(fn ($type) => [$type->id => ['name' => $type->name, 'key' => $type->key]]));
        locale = @json($locale);
    </script>
    @vite('resources/js/ruby/credentials.js')
@endpush
