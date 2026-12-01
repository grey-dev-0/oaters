@props(['id', 'ref', 'color', 'title', 'members', 'edit' => false])

<modal id="{{$id}}" ref="{{$ref}}" static color="{{$color}}">
    <template #header>{{$title}}</template>
    <vue-form id="{{$id}}-form" ref="{{$ref}}Form" large="3" ajax action="{{url('r/notices/'.($edit? 'update' : 'create'))}}">
        @if($edit)
            <input type="hidden" name="id" :value="openNotice.id">
        @endif
        <vue-field name="contact_id" type="select2" id="{{($edit)? 'e_' : ''}}notice-recipient">
            {{trans('ruby::notices.recipient')}}
            <template #options>
                @foreach($members as $memberId => $memberName)
                    <option value="{{$memberId}}">{{$memberName}}</option>
                @endforeach
            </template>
        </vue-field>
        <vue-field name="type" type="select" id="{{($edit)? 'e_' : ''}}notice-type">
            {{trans('common::words.type')}}
            <template #options>
                <option value="notice">{{trans('ruby::notices.types.notice')}}</option>
                <option value="warning">{{trans('ruby::notices.types.warning')}}</option>
                <option value="termination">{{trans('ruby::notices.types.termination')}}</option>
            </template>
        </vue-field>

        <div class="form-group row">
            <label class="col-12 col-sm-6 col-md-3 col-lg-3 col-form-label">{{trans('ruby::notices.content')}}</label>
            <div class="col-12 col-sm-6 col-md-9 col-lg-9">
                <textarea name="content" id="{{($edit)? 'e_' : ''}}notice-content" rows="4"
                          :class="'form-control' + (error('content')? ' border-danger' : '')"></textarea>
                <small class="text-danger d-block" v-if="error('content')">@{{ error('content') }}</small>
            </div>
        </div>
    </vue-form>
    <template #footer>
        <div class="btn btn-outline-secondary" data-dismiss="modal">{{trans('common::words.cancel')}}</div>
        <div class="btn btn-{{$color}} text-white" @click="submit('{{$ref}}')">{{trans('common::words.save')}}</div>
    </template>
</modal>
