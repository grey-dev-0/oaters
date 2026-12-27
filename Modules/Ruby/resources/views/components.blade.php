@extends('ruby::master')

@section('title')
    <title>OATERS: {{trans('common::words.components')}}</title>
@stop

@section('content')
    <div class="row">
        <breadcrumb>
            <bc-item url="{{url('r')}}">Ruby</bc-item>
            <bc-item active>{{trans('common::words.components')}}</bc-item>
        </breadcrumb>
    </div>

    <div class="row">
        <div class="col">
            <alert id="toast" ref="toast" :color="toast.color" :content="toast.content"></alert>

            <card title="{{trans('common::words.components')}}" color="indigo-3">
                <template #toolbar>
                    @can('manage-payroll-components')
                        <div class="btn btn-sm btn-success" title="{{trans('ruby::components.new')}}" @click="recordComponent"><i class="fa fas fa-plus align-middle"></i><span class="d-none d-sm-inline-block ml-2">{{trans('ruby::components.new')}}</span></div>
                    @endcan
                </template>

                <vue-datafilter :cols="4" datatable-ref="componentsTable">
                    <dt-filter name="type" type="select" :values="{basic: '{{__('ruby::components.types.basic')}}', allowance: '{{__('ruby::components.types.allowance')}}', incentive: '{{__('ruby::components.types.incentive')}}'}" label="{{__('common::words.type')}}"></dt-filter>
                </vue-datafilter>

                <vue-datatable datatable-id="components-table" ref="componentsTable" :sort="[[1, 'asc'], [0, 'asc']]" :ajax-complete="renderActions">
                    <dt-column name="ordered_locale.title" data="translations.0.title">{{trans('ruby::components.title')}}</dt-column>
                    <dt-column name="type" :data="renderType">{{trans('common::words.type')}}</dt-column>
                    <dt-column name="salary_components_count" data="salary_components_count" :searchable="false">{{trans('ruby::components.usage')}}</dt-column>
                    <dt-column :orderable="false" :searchable="false" class-name="nowrap" name="actions" data="actions">{{trans('common::words.actions')}}</dt-column>
                </vue-datatable>
            </card>
        </div>
    </div>

    @can('manage-payroll-components')
        <x-ruby::modals.component-form id="create-component" ref="createComponent" color="green-2" :title="trans('ruby::components.new')"/>
        <x-ruby::modals.component-form id="update-component" ref="updateComponent" color="blue-3" :title="trans('ruby::components.edit')" edit/>
    @endcan
@endsection

@push('scripts')
    <script type="text/javascript">
        @php
            $locale = [
                'components' => \Arr::only(trans('ruby::components'), ['confirm_delete']),
                'types' => trans('ruby::components.types')
            ];
        @endphp
        locale = @json($locale);
    </script>
    @vite('resources/js/ruby/components.js')
@endpush
