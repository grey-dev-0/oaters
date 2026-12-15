@props(['id', 'ref', 'color', 'title', 'members', 'edit' => false])

<modal id="{{$id}}" ref="{{$ref}}" static color="{{$color}}">
    <template #header>{{$title}}</template>
    <vue-form id="{{$id}}-form" ref="{{$ref}}Form" large="3" ajax action="{{url('r/leaves/'.($edit? 'update' : 'create'))}}">
        @if($edit)
            <input type="hidden" name="id" :value="openLeave.id">
        @endif
        <vue-field name="contact_id" type="select2" id="{{($edit)? 'e_' : ''}}leave-member">
            {{trans('ruby::leaves.member')}}
            <template #options>
                @foreach($members as $memberId => $memberName)
                    <option value="{{$memberId}}">{{$memberName}}</option>
                @endforeach
            </template>
        </vue-field>
        <vue-field name="type" type="select" id="{{($edit)? 'e_' : ''}}leave-type">
            {{trans('common::words.type')}}
            <template #options>
                <option value="sick">{{trans('ruby::leaves.types.sick')}}</option>
                <option value="casual">{{trans('ruby::leaves.types.casual')}}</option>
                <option value="annual">{{trans('ruby::leaves.types.annual')}}</option>
            </template>
        </vue-field>
        <vue-field name="starts_at" type="daterange" id="{{($edit)? 'e_' : ''}}leave-starts_at">{{trans('ruby::leaves.starts_at')}}</vue-field>
        <vue-field name="ends_at" type="daterange" id="{{($edit)? 'e_' : ''}}leave-ends_at">{{trans('ruby::leaves.ends_at')}}</vue-field>
    </vue-form>
    <template #footer>
        <div class="btn btn-outline-secondary" data-dismiss="modal">{{trans('common::words.cancel')}}</div>
        <div class="btn btn-{{$color}} text-white" @click="submit('{{$ref}}')">{{trans('common::words.save')}}</div>
    </template>
</modal>
