<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Execution queue · Wraeclast</title><link rel="stylesheet" href="/observatory.css"></head><body>
<header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/markets">Markets</a><a href="/stash">Personal stash</a></nav></header>
<main><h1>Execution queue</h1>@if($errors->any())<p role="alert">{{$errors->first()}}</p>@endif
@foreach(['Queued'=>'Reserved entries','Executed'=>'Open positions'] as $status=>$section)<h2>{{$section}}</h2>
@forelse($positions->where('status',$status) as $s)@php($unit=$labels[$s->denomination] ?? $s->denomination)
<article><strong><a href="/opportunities/{{$s->id}}">{{$labels[$s->item] ?? $s->item}}</a></strong>
<p>{{$s->league}} · {{$s->strategy}} · comparison {{(float)$s->target}} {{$unit}}</p>
@if($status==='Queued')<p>Reserved for one unit: {{(float)$s->price}} {{$unit}}. Review by {{$s->review_at}} UTC. Confirm current ask, size and gold in game before entering.</p>
<form method="post" action="/signals/{{$s->id}}/release">@csrf<button>Release reservation</button></form>
@else<p>Recorded one-unit acquisition cost {{(float)$entries[$s->id]}} {{$unit}}. Confirm current bid and net proceeds in game.</p>@endif
<form method="post" action="/record/{{$s->id}}">@csrf<input type="hidden" name="side" value="{{$status==='Queued'?'buy':'sell'}}"><label>{{$status==='Queued'?'Confirmed purchase cost':'Confirmed sale proceeds'}} ({{$unit}})<input required type="number" min="0.0001" step="0.0001" name="amount" @if($status==='Queued') max="{{$s->price}}" @endif></label><button>Record {{$status==='Queued'?'purchase':'sale'}}</button></form></article>
@empty<p>{{$status==='Queued'?'No opportunities queued.':'No open positions.'}}</p>@endforelse @endforeach
</main></body></html>
