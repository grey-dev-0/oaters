@props(['id', 'ref', 'color', 'title'])

<modal id="{{$id}}" ref="{{$ref}}" static color="{{$color}}">
    <template #header>{{$title}}</template>
    <vue-form id="{{$id}}-form" ref="{{$ref}}Form" large="3" ajax action="{{url('r/leaves/request')}}">
        <vue-field name="type" type="select" id="leave-type">
            {{trans('common::words.type')}}
            <template #options>
                <option value="sick">{{trans('ruby::leaves.types.sick')}}</option>
                <option value="casual">{{trans('ruby::leaves.types.casual')}}</option>
                <option value="annual">{{trans('ruby::leaves.types.annual')}}</option>
            </template>
        </vue-field>
        <vue-field name="starts_at" type="daterange" id="leave-starts_at">{{trans('ruby::leaves.starts_at')}}</vue-field>
        <vue-field name="ends_at" type="daterange" id="leave-ends_at">{{trans('ruby::leaves.ends_at')}}</vue-field>
    </vue-form>
    <template #footer>
        <div class="btn btn-outline-secondary" data-dismiss="modal">{{trans('common::words.cancel')}}</div>
        <div class="btn btn-{{$color}} text-white" @click="submit('{{$ref}}')">{{trans('common::words.save')}}</div>
    </template>
</modal>
