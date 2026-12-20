@extends('layouts.admin')
@section('title', 'Returning to WordPress')

@section('content')
<div class="max-w-xl">
    <div class="card card-body">
        <p class="font-medium text-ink">Approved. Taking you back to {{ $siteName }}'s WordPress to finish connecting…</p>
        <a id="back-to-wordpress" href="{{ $back }}" class="btn btn-primary mt-4">Back to WordPress</a>
    </div>
</div>
<script>document.getElementById('back-to-wordpress') && window.location.replace(document.getElementById('back-to-wordpress').href);</script>
@endsection
