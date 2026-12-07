@php($tone = $state->tone())
<span class="badge badge-{{ $tone }}"><span class="badge-dot"></span>{{ $state->label() }}</span>
