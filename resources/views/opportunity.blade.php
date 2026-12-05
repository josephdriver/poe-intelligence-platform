<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{$labels[$signal->item] ?? $signal->item}} · Opportunity research</title><link rel="stylesheet" href="/observatory.css"></head><body>
@php($unit=$labels[$signal->denomination] ?? $signal->denomination)
<header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/queue">Execution queue</a><a href="/stash">Personal stash</a><a href="/operations">System health</a></nav></header>
<main><p>{{$signal->league}} · {{$signal->source}} · {{$signal->origin}}</p>
<h1>{{$labels[$signal->item] ?? $signal->item}}</h1><p>{{$signal->strategy}} v{{$signal->version}} · {{$signal->status}} · review by {{$signal->review_at}} UTC</p>
@if($errors->any())<p role="alert">{{$errors->first()}}</p>@endif
@if($review)<h2>Codex research note</h2><p>Guide role: {{$review->role}} · reviewed {{$review->reviewed_at}} UTC. {{$review->verification}}</p>@if($review->url)<a href="{{$review->url}}">Read the source</a>@endif @endif
<h2>Evidence and calculation</h2>
<p>Entry ceiling {{number_format($signal->price,4)}} {{$unit}} per unit at {{$signal->observed_at}} UTC.
Historical comparison {{number_format($signal->target,4)}} {{$unit}}, a {{number_format(100*($signal->target/$signal->price-1),1)}}% gap. Net profit, fill probability and holding time are unknown.</p>
@if($signal->volume !== null)<p>{{number_format($signal->volume)}} units traded in the observation.</p>@endif
<p>Latest reference {{number_format($current->price,4)}} {{$unit}} at {{$current->observed_at}} UTC.
@if(now()->subHours(2)->gt($current->observed_at)) Stale reference. @endif</p>
@if($signal->source==='ggg-hourly')<p><a href="https://web.poecdn.com/api/currency-exchange/poe2/{{strtotime($signal->observed_at.' UTC')-3600}}">Official hourly exchange digest</a></p>@endif
@foreach($evidence as $e)<article><p>{{$e->reason}}</p><p>{{$e->risk}}</p><a href="{{$e->url}}">Supporting source</a></article>@endforeach
@foreach($mentions as $mention)<article><a href="{{$mention->url}}">{{$mention->creator}}</a><p>{{$mention->published_at}} UTC · {{$mention->excerpt}}</p><p>{{ $mention->extractor ?? 'Extraction method unrecorded' }}</p></article>@endforeach
<a href="{{url('/observatory').'?'.http_build_query($scope+['item'=>$signal->item])}}">Open commodity price history</a>
<h2>Execution checklist</h2><ol><li>Look up the pair in game. Confirm an available one-unit ask at or below the entry ceiling.</li><li>Check the opposing bid, quantity, spread and gold cost. Skip if the margin disappears or the review time passes.</li><li>Queue only after checking your budget. Record the amount you manually paid. Confirm an exit bid in game before selling and recording net proceeds.</li></ol>
@if(in_array($signal->status,['Under validation','Available','Queued']) && now()->lt($signal->review_at))
@foreach($signal->status==='Queued'?['release']:['queue','dismiss'] as $action)<form method="post" action="/signals/{{$signal->id}}/{{$action}}">@csrf <button>{{ucfirst($action)}}</button></form>@endforeach @endif
@if(in_array($signal->status,['Queued','Executed']))<form method="post" action="/record/{{$signal->id}}">@csrf<input type="hidden" name="side" value="{{$signal->status==='Queued'?'buy':'sell'}}"><label>Confirmed one-unit {{$signal->status==='Queued'?'purchase cost':'sale proceeds'}} ({{$unit}})<input required type="number" name="amount" min="0.0001" step="0.0001"></label><button>Record manual fill</button></form>@endif
<h2>Recorded fills</h2>@forelse($fills as $fill)<p>{{$fill->side}} · {{$fill->amount}} {{$unit}} · {{$fill->recorded_at}} UTC</p>@empty<p>No manual fills recorded.</p>@endforelse
<h2>Entry and subsequent exit</h2>
@if($ordered)
<p>Decision at {{$signal->detected_at}} UTC. @if($signal->entry_budget === null)Historical wallet budget unknown. The comparison uses the recorded entry ceiling only.@else One-unit budget at decision time {{number_format($signal->entry_budget,4)}} {{$unit}}.@endif</p>
<p>Compare one unit at completed hourly average prices with retaining its purchase cost in {{$unit}}. Fills, available quantity, spread and gold costs are unknown.</p>
@foreach($ordered as $hours => $outcome)
<article><strong>{{$hours}} hours · {{$outcome['status']}}</strong>
@if($entry = $outcome['entry'])<p>Entry reference {{number_format($entry['price'],4)}} {{$unit}} at {{$entry['time']}} UTC.</p>@endif
@if($exit = $outcome['exit'])<p>Exit reference {{number_format($exit['price'],4)}} {{$unit}} at {{$exit['time']}} UTC. Holding the starting currency retains {{number_format($entry['price'],4)}} {{$unit}}. Gross difference {{number_format($exit['price'] - $entry['price'],4)}} {{$unit}} before costs.</p>@elseif($outcome['mark'] !== null)<p>Open paper position marked at {{number_format($outcome['mark'],4)}} {{$unit}} at the last completed hour. Holding the starting currency retains {{number_format($entry['price'],4)}} {{$unit}}. Marked difference {{number_format($outcome['mark'] - $entry['price'],4)}} {{$unit}} before costs.</p>@elseif($outcome['status'] === 'No qualifying entry before expiry')<p>The starting currency was retained throughout the comparison.</p>@endif</article>
@endforeach
@else<p>Requires an hourly GGG series and a recorded decision time.</p>@endif
<h2>Paper evaluation</h2>@forelse($evaluations as $v)<article><strong>{{$v->hours}} hours</strong><p>{{number_format($v->movement,2)}}% end movement · {{number_format($v->favourable,2)}}% maximum favourable · {{number_format($v->adverse,2)}}% maximum adverse. Target {{$v->target_seen?'reached':'missed'}}. Fill unverified.</p></article>@empty<p>No complete evaluation horizon available.</p>@endforelse</main></body></html>
