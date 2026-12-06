@if($references->isNotEmpty())
<h2>Current-league guide references</h2>
@foreach($references as $ref)
<p><a href="{{ $ref->url }}">{{ $ref->creator }} · {{ $ref->build }}</a> · {{ $labels[$ref->item] ?? $ref->item }} · {{ $ref->role }} · {{ $ref->published_at }} UTC<br><q>{{ $ref->evidence }}</q></p>
@endforeach
@endif
<h2>Source evidence</h2>
@forelse($sources as $source)
<details><summary>{{ $source->title }}</summary>
<p><a href="{{ $source->url }}">{{ $source->creator }}</a> · {{ $source->published_at }} UTC</p>
<p>{{ $source->body }}</p>
@foreach($passages->get($source->id, collect()) as $passage)
<p>{{ $passage->section }} · {{ $labels[$passage->item] ?? $passage->item }} · {{ $passage->role }} · {{ $passage->extractor }}<br><q>{{ $passage->excerpt }}</q></p>
@endforeach
@if(str_starts_with($source->creator, 'youtube:'))
<p>{{ $transcripts->get($source->id) ?? 'Spoken claims unknown until a permitted transcript is imported.' }}</p>
<form method="post" action="/build-watch/videos/{{ $source->id }}/transcript">@csrf
<label>Transcript permission<select name="permission" required><option value="">Choose permission</option><option value="creator-supplied">Creator-supplied</option><option value="authorized">Authorized</option></select></label>
<label>Transcript text<textarea name="body" required maxlength="100000"></textarea></label>
<label><input type="checkbox" name="remote_allowed" value="1">Permission includes remote AI processing</label><button>Import transcript</button></form>
@endif
</details>
@empty<p>No guide feeds or YouTube uploads discovered yet.</p>@endforelse
