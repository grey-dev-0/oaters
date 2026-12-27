<div vue-template>
    @can('manage-payroll-components')
        <span class="text-success edit ml-2" role="button" title="{{trans('common::words.edit')}}" @click="editComponent"><i class="fas fa-lg fa-edit"></i></span>
        <span class="text-danger delete ml-2" role="button" title="{{trans('common::words.delete')}}" @click="deleteComponent"><i class="fas fa-lg fa-trash"></i></span>
    @endcan
</div>
