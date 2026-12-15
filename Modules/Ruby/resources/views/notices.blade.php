@extends('ruby::master')

@section('title')
    <title>OATERS: {{trans('ruby::words.notices')}}</title>
@stop

@section('content')
    <div class="row">
        <breadcrumb>
            <bc-item url="{{url('r')}}">Ruby</bc-item>
            <bc-item active>{{trans('ruby::words.notices')}}</bc-item>
        </breadcrumb>
    </div>

    <div class="row">
        <div class="col">
            <alert id="toast" ref="toast" :color="toast.color" :content="toast.content"></alert>

            <card title="{{trans('ruby::words.notices')}}" color="blue-2">
                <template #toolbar>
                    @can('manage-notices')
                        <div class="btn btn-sm btn-primary text-white mr-1" title="{{trans('ruby::notices.new')}}" @click="addNotice"><i class="fa fas fa-plus align-middle"></i></div>
                    @endcan
                </template>

                <vue-datafilter :cols="4" datatable-ref="noticesTable">
                    <dt-filter name="recipient.name" type="text" label="{{trans('ruby::notices.recipient')}}"></dt-filter>
                    <dt-filter name="author.name" type="text" label="{{trans('ruby::notices.author')}}"></dt-filter>
                    <dt-filter name="type" type="select" :values="{notice: '{{__('ruby::notices.types.notice')}}', warning: '{{__('ruby::notices.types.warning')}}', termination: '{{__('ruby::notices.types.termination')}}'}" label="{{__('common::words.type')}}"></dt-filter>
                    <dt-filter name="r_notices.created_at" type="date" label="{{trans('common::words.created_at')}}"></dt-filter>
                </vue-datafilter>

                <vue-datatable datatable-id="notices-table" ref="noticesTable" :sort="[[5, 'desc']]" :ajax-complete="renderActions">
                    <dt-column name="recipient.name" :data="renderRecipient">{{trans('ruby::notices.recipient')}}</dt-column>
                    <dt-column name="author.name" data="author.name" :searchable="false">{{trans('ruby::notices.author')}}</dt-column>
                    <dt-column name="type" :data="renderType">{{trans('common::words.type')}}</dt-column>
                    <dt-column name="content" :data="renderContent" :searchable="false" :orderable="false">{{trans('ruby::notices.content')}}</dt-column>
                    <dt-column name="payrollPayment.paid_at" :data="renderPayment" :searchable="false" :orderable="false">{{trans('ruby::notices.payment')}}</dt-column>
                    <dt-column name="r_notices.created_at" data="created_at" :searchable="false">{{trans('common::words.created_at')}}</dt-column>
                    <dt-column :orderable="false" :searchable="false" class-name="nowrap text-right" name="actions" data="actions">{{trans('common::words.actions')}}</dt-column>
                </vue-datatable>
            </card>
        </div>
    </div>

    @can('manage-notices')
        <x-ruby::modals.notice-form id="create-notice" ref="createNotice" color="blue-2" :title="trans('ruby::notices.new')" :members="$members"/>
        <x-ruby::modals.notice-form id="update-notice" ref="updateNotice" color="teal-2" :title="trans('ruby::notices.edit')" :members="$members" edit/>
    @endcan
@endsection

@push('scripts')
    <script>
        @php
            $locale = [
                'common' => \Arr::only(trans('common::words'), 'unassigned'),
                'notices' => \Arr::only(trans('ruby::notices'), ['confirm_delete', 'see_more', 'see_less']),
                'types' => trans('ruby::notices.types')
            ];
        @endphp
        let members = @json($members);
        locale = @json($locale);
    </script>
    @vite('resources/js/ruby/notices.js')
@endpush
