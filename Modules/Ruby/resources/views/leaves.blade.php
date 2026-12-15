@extends('ruby::master')

@section('title')
    <title>OATERS: {{trans('ruby::words.leaves')}}</title>
@stop

@section('content')
    <div class="row">
        <breadcrumb>
            <bc-item url="{{url('r')}}">Ruby</bc-item>
            <bc-item active>{{trans('ruby::words.leaves')}}</bc-item>
        </breadcrumb>
    </div>

    <div class="row">
        <div class="col">
            <alert id="toast" ref="toast" :color="toast.color" :content="toast.content"></alert>

            <card title="{{trans('ruby::words.leaves')}}" color="blue-2">
                <template #toolbar>
                    @if(auth()->user()->contact)
                        <div class="btn btn-sm btn-primary text-white mr-1" title="{{trans('ruby::leaves.request')}}" @click="requestLeave"><i class="fa fas fa-plus align-middle"></i></div>
                    @endif
                    @can('manage-leaves')
                        <div class="btn btn-sm btn-teal-2 text-white mr-1" title="{{trans('ruby::leaves.record')}}" @click="recordLeave"><i class="fa fas fa-calendar-plus align-middle"></i></div>
                    @endcan
                </template>

                <vue-datafilter :cols="4" datatable-ref="leavesTable">
                    <dt-filter name="contact.name" type="text" label="{{trans('ruby::leaves.member')}}"></dt-filter>
                    <dt-filter name="type" type="select" :values="{sick: '{{__('ruby::leaves.types.sick')}}', casual: '{{__('ruby::leaves.types.casual')}}', annual: '{{__('ruby::leaves.types.annual')}}'}" label="{{__('common::words.type')}}"></dt-filter>
                    <dt-filter name="status" type="select" :values="{pending: '{{__('ruby::leaves.statuses.pending')}}', approved: '{{__('ruby::leaves.statuses.approved')}}', rejected: '{{__('ruby::leaves.statuses.rejected')}}'}" label="{{__('ruby::leaves.status')}}"></dt-filter>
                    <dt-filter name="r_leaves.starts_at" type="date" label="{{trans('ruby::leaves.starts_at')}}"></dt-filter>
                </vue-datafilter>

                <vue-datatable datatable-id="leaves-table" ref="leavesTable" :sort="[[3, 'desc']]" :ajax-complete="renderActions">
                    <dt-column name="contact.name" :data="renderMember">{{trans('ruby::leaves.member')}}</dt-column>
                    <dt-column name="type" :data="renderType">{{trans('common::words.type')}}</dt-column>
                    <dt-column name="status" :data="renderStatus" :searchable="false">{{trans('ruby::leaves.status')}}</dt-column>
                    <dt-column name="r_leaves.starts_at" :data="renderStartsAt" :searchable="false">{{trans('ruby::leaves.starts_at')}}</dt-column>
                    <dt-column name="r_leaves.ends_at" :data="renderEndsAt" :searchable="false">{{trans('ruby::leaves.ends_at')}}</dt-column>
                    <dt-column :orderable="false" :searchable="false" class-name="nowrap text-right" name="actions" data="actions">{{trans('common::words.actions')}}</dt-column>
                </vue-datatable>
            </card>
        </div>
    </div>

    @if(auth()->user()->contact)
        <x-ruby::modals.leave-request-form id="request-leave" ref="requestLeaveModal" color="blue-2" :title="trans('ruby::leaves.request_title')"/>
    @endif
    @can('manage-leaves')
        <x-ruby::modals.leave-form id="create-leave" ref="createLeave" color="teal-2" :title="trans('ruby::leaves.record_title')" :members="$members"/>
        <x-ruby::modals.leave-form id="update-leave" ref="updateLeave" color="teal-2" :title="trans('ruby::leaves.edit_title')" :members="$members" edit/>
    @endcan
@endsection

@push('scripts')
    <script>
        @php
            $locale = [
                'common' => \Arr::only(trans('common::words'), 'unassigned'),
                'leaves' => \Arr::only(trans('ruby::leaves'), ['confirm_delete']),
                'types' => trans('ruby::leaves.types'),
                'statuses' => trans('ruby::leaves.statuses')
            ];
        @endphp
        viewer = @json(['id' => auth()->user()->contact?->id]);
        let members = @json($members);
        locale = @json($locale);
    </script>
    @vite('resources/js/ruby/leaves.js')
@endpush
