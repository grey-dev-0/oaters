<div vue-template>
    @can('manage-notices')
        <span class="text-primary edit mr-1" role="button" title="{{trans('common::words.edit')}}" @click="editNotice"><i class="fas fa-lg fa-edit"></i></span>
        <span class="text-danger delete mr-1" role="button" title="{{trans('common::words.delete')}}" @click="deleteNotice"><i class="fas fa-lg fa-trash"></i></span>
    @endcan
</div>
