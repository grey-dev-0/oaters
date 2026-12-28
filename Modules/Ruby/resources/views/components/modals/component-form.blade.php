@props(['id', 'ref', 'color', 'title', 'edit' => false])

<modal id="{{$id}}" ref="{{$ref}}" static color="{{$color}}">
    <template #header>{{$title}}@if($edit) - @{{ openComponent.title }}@endif</template>
    <vue-form id="{{$id}}-form" ref="{{$ref}}Form" large="3" ajax action="{{url('r/components/'.($edit? 'update' : 'create'))}}">
        @if($edit)
            <input type="hidden" name="id" :value="openComponent.id">
        @endif
        <vue-field name="type" type="select" id="{{($edit)? 'e_' : ''}}component-type">
            {{trans('common::words.type')}}
            <template #options>
                <option value="basic">{{trans('ruby::components.types.basic')}}</option>
                <option value="allowance">{{trans('ruby::components.types.allowance')}}</option>
                <option value="incentive">{{trans('ruby::components.types.incentive')}}</option>
            </template>
        </vue-field>
        <vue-field name="en[title]" type="text" id="{{($edit)? 'e_' : ''}}title-en">{{trans('ruby::components.title')}} ({{trans('common::words.english')}})</vue-field>
        <vue-field name="ar[title]" type="text" id="{{($edit)? 'e_' : ''}}title-ar">{{trans('ruby::components.title')}} ({{trans('common::words.arabic')}})</vue-field>
    </vue-form>
    <template #footer>
        <div class="btn btn-outline-secondary" data-dismiss="modal">{{trans('common::words.cancel')}}</div>
        <div class="btn btn-{{$color}} text-white" @click="submit('{{$ref}}')">{{trans('common::words.save')}}</div>
    </template>
</modal>
