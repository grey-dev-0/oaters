<div vue-template>
    <span class="text-primary download ml-2" role="button" title="{{trans('ruby::credentials.download')}}" @click="downloadCredential"><i class="fas fa-lg fa-download"></i></span>
    @can('manage-credentials')
        <span class="text-success edit ml-2" role="button" title="{{trans('common::words.edit')}}" @click="editCredential"><i class="fas fa-lg fa-edit"></i></span>
        <span class="text-danger delete ml-2" role="button" title="{{trans('common::words.delete')}}" @click="deleteCredential"><i class="fas fa-lg fa-trash"></i></span>
    @endcan
</div>
