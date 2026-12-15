<div vue-template>
    <span class="text-primary profile ml-2" role="button" title="{{trans('common::words.profile')}}" @click="showProfile"><i class="fas fa-lg fa-address-card"></i></span>
    <span class="text-success edit ml-2" role="button" title="{{trans('common::words.edit')}}" @click="editContact"><i class="far fa-lg fa-edit"></i></span>
    <span class="text-danger delete ml-2" role="button" title="{{trans('common::words.delete')}}" @click="deleteContact"><i class="fas fa-lg fa-trash-can"></i></span>
    <span class="text-warning reactivate ml-2" role="button" title="{{trans('common::words.reactivate')}}" @click="reactivateContact" style="display: none;"><i class="fas fa-lg fa-rotate-left"></i></span>
</div>
