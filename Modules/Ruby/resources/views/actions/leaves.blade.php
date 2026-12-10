<div vue-template>
    @can('manage-leaves')
        <span class="text-success approve mr-1" role="button" title="{{trans('ruby::leaves.approve')}}" @click="approveLeave"><i class="fas fa-lg fa-check"></i></span>
        <span class="text-danger reject mr-1" role="button" title="{{trans('ruby::leaves.reject')}}" @click="rejectLeave"><i class="fas fa-lg fa-times"></i></span>
        <span class="text-primary edit mr-1" role="button" title="{{trans('common::words.edit')}}" @click="editLeave"><i class="fas fa-lg fa-edit"></i></span>
        <span class="text-danger delete mr-1" role="button" title="{{trans('common::words.delete')}}" @click="deleteLeave"><i class="fas fa-lg fa-trash"></i></span>
    @endcan
    <span class="text-warning withdraw mr-1" role="button" title="{{trans('ruby::leaves.withdraw')}}" @click="withdrawLeave"><i class="fas fa-lg fa-undo"></i></span>
</div>
