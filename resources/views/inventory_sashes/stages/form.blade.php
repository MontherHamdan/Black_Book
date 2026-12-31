@extends('inventory_sashes.layout')
@section('page_title', $stage->exists ? __('inventory_sashes.edit_stage') : __('inventory_sashes.add_stage'))
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/sash-stage-form.css') }}?v={{ filemtime(public_path('css/sash-stage-form.css')) }}">
@endpush
@section('content')
@php($members = session()->hasOldInput() ? (array) old('users', []) : ($stage->exists ? $stage->users->modelKeys() : []))
<div class="stage-editor">
    <header class="stage-editor-heading">
        <a href="{{ route('inventory-sashes.stages.index') }}"><i class="mdi {{ app()->isLocale('ar') ? 'mdi-arrow-right' : 'mdi-arrow-left' }}" aria-hidden="true"></i> {{ __('inventory_sashes.stages') }}</a>
        <h2>@yield('page_title')</h2>
    </header>
    <form method="POST" action="{{ $stage->exists ? route('inventory-sashes.stages.update', $stage) : route('inventory-sashes.stages.store') }}">
        @csrf
        @if($stage->exists) @method('PUT') @endif
        @include('inventory_sashes.validation')
        <div class="stage-editor-grid">
            <section class="stage-panel" aria-labelledby="stage-details-title">
                <h3 id="stage-details-title"><i class="mdi mdi-layers-outline" aria-hidden="true"></i> {{ __('inventory_sashes.stage_details') }}</h3>
                <div class="stage-identity">
                    <div>
                        <label for="stage-name">{{ __('inventory_sashes.stage_name') }}</label>
                        <input class="form-control" id="stage-name" name="name_ar" placeholder="{{ __('inventory_sashes.stage_name_example') }}" maxlength="150" required value="{{ old('name_ar', $stage->name_ar) }}">
                    </div>
                    <div>
                        <label for="stage-code">{{ __('inventory_sashes.stage_code') }}</label>
                        <input class="form-control" id="stage-code" name="code" dir="auto" placeholder="EMB" maxlength="50" required value="{{ old('code', $stage->code) }}">
                    </div>
                </div>
                <label for="stage-description">{{ __('inventory_sashes.description') }} <small>{{ __('inventory_sashes.optional') }}</small></label>
                <textarea class="form-control" id="stage-description" name="description" rows="3" maxlength="5000">{{ old('description', $stage->description) }}</textarea>
                <div class="stage-state">
                    <label for="stage-active">{{ __('inventory_sashes.stage_is_active') }}</label>
                    <input type="hidden" name="is_active" value="0">
                    <span class="form-switch"><input class="form-check-input" type="checkbox" role="switch" id="stage-active" name="is_active" value="1" @checked(old('is_active', $stage->is_active))></span>
                </div>
            </section>
            <section class="stage-panel stage-team" aria-labelledby="stage-team-title">
                <h3 id="stage-team-title"><i class="mdi mdi-account-multiple-outline" aria-hidden="true"></i> {{ __('inventory_sashes.stage_team') }}</h3>
                <p id="team-hint">{{ __('inventory_sashes.stage_team_hint') }}</p>
                <div class="stage-team-label">
                    <label for="stage-users">{{ __('inventory_sashes.staff') }}</label>
                    <output id="team-count" for="stage-users" aria-live="polite" data-label="{{ __('inventory_sashes.selected_count') }}">{{ __('inventory_sashes.selected_count', ['count' => count($members)]) }}</output>
                </div>
                <select id="stage-users" class="form-select" name="users[]" data-search-select="{{ __('inventory_sashes.search_staff') }}" multiple aria-describedby="team-hint">
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" data-email="{{ $user->email }}" @selected(in_array($user->id, $members))>{{ $user->name }}</option>
                    @endforeach
                </select>
            </section>
        </div>
        <footer class="stage-editor-footer">
            <button class="btn btn-success px-4" type="submit"><i class="mdi mdi-check" aria-hidden="true"></i> {{ __('inventory_sashes.save_stage') }}</button>
            <a class="btn btn-light" href="{{ route('inventory-sashes.stages.index') }}">{{ __('inventory_sashes.back') }}</a>
        </footer>
    </form>
</div>
@endsection
