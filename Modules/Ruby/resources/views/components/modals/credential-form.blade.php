@props(['id', 'ref', 'color', 'title', 'members', 'types', 'edit' => false])

<modal id="{{$id}}" ref="{{$ref}}" static color="{{$color}}">
    <template #header>{{$title}}</template>
    <vue-form id="{{$id}}-form" ref="{{$ref}}Form" large="3" ajax action="{{url('r/credentials/'.($edit? 'update' : 'create'))}}">
        @if($edit)
            <input type="hidden" name="id" :value="openCredential.id">
        @endif
        <vue-field name="contact_id" type="select2" id="{{($edit)? 'e_' : ''}}credential-member">
            {{trans('ruby::credentials.member')}}
            <template #options>
                @foreach($members as $memberId => $memberName)
                    <option value="{{$memberId}}">{{$memberName}}</option>
                @endforeach
            </template>
        </vue-field>
        <vue-field name="credential_type_id" type="select" id="{{($edit)? 'e_' : ''}}credential-type">
            {{trans('common::words.type')}}
            <template #options>
                @foreach($types as $type)
                    <option value="{{$type->id}}">{{$type->name}}</option>
                @endforeach
            </template>
        </vue-field>
        <vue-field name="title" type="text" id="{{($edit)? 'e_' : ''}}credential-title">{{trans('ruby::credentials.document_title')}}</vue-field>
        <vue-field name="starts_at" type="daterange" id="{{($edit)? 'e_' : ''}}credential-starts_at">{{trans('ruby::credentials.starts_at')}}</vue-field>
        <vue-field name="ends_at" type="daterange" id="{{($edit)? 'e_' : ''}}credential-ends_at">{{trans('ruby::credentials.ends_at')}}</vue-field>
        <vue-field name="file" type="file" id="{{($edit)? 'e_' : ''}}credential-file">{{trans($edit? 'ruby::credentials.replace_file' : 'ruby::credentials.file')}}</vue-field>
    </vue-form>
    <template #footer>
        <div class="btn btn-outline-secondary" data-dismiss="modal">{{trans('common::words.cancel')}}</div>
        <div class="btn btn-{{$color}} text-white" @click="submit('{{$ref}}')">{{trans('common::words.save')}}</div>
    </template>
</modal>
