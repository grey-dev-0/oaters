<div vue-template>
    @can('manage-notices')
        <span class="text-primary edit ml-2" role="button" title="{{trans('common::words.edit')}}" @click="editNotice"><i class="fas fa-lg fa-edit"></i></span>
        <span class="text-danger delete ml-2" role="button" title="{{trans('common::words.delete')}}" @click="deleteNotice"><i class="fas fa-lg fa-trash"></i></span>
    @endcan
</div>
