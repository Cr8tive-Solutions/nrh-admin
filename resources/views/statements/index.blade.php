@extends('layouts.admin')

@section('title', 'Statements of Account')
@section('page-title', 'Statements of Account')

@section('content')

@include('statements._filters')

<div class="bg-white rounded-lg border border-gray-200" style="padding:48px 20px; text-align:center;">
    <div style="display:flex; flex-direction:column; align-items:center; gap:8px;">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" style="color:var(--ink-200);"><path d="M4 4h16v16H4z"/><path d="M8 9h8M8 13h8M8 17h5"/></svg>
        <span style="font-size:13px; color:var(--ink-400);">Choose a customer and period to see their statement.</span>
    </div>
</div>

@endsection
