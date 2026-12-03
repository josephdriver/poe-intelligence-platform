<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Practice stash</title><link rel="stylesheet" href="/observatory.css"></head>
<body><header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/stash">Personal stash</a></nav></header>
<main><p>Synthetic character and inventory · Read-only practice</p><h1>{{$profile['name']}}</h1>
<p>{{$profile['character']}}. {{$profile['schedule']}}. Reforging Bench unlocked in this scenario.</p>
<h2>Session budget</h2><p>{{$profile['cash']}} Exalted Orbs in cash · {{$profile['upgrade_reserve']}} reserved for an upgrade · {{$available}} available · {{$max_entry}} maximum per opportunity. Extra trading steps need at least {{$profile['minimum_extra_for_another_step']}} Ex of estimated upside to merit a manual check.</p>
<h2>What to do with your drops</h2><p>{{$league ?? 'No league configured'}} · GGG hourly exchange observations. Priced surplus appears in descending reference value. Actual proceeds depend on the bids available when you play.</p>
@foreach($lots as $lot)
<article><h3>{{$lot['name']}}</h3><p>{{$lot['owned']}} owned · {{$lot['keep']}} reserved · {{$lot['free']}} available</p><p>{{$lot['action']}}</p>
@if($lot['quote_id'])
<p>Surplus reference value {{number_format($lot['surplus_mark'],2)}} Ex · {{$lot['observed_at']}} UTC · {{$lot['fresh'] ? 'Recent observation' : 'Stale observation'}}</p>
@if($route = $lot['route'])
<p>For {{$lot['free']}} units, the completed hour implies {{$lot['historical_direct']}} Ex directly or {{$route['out']}} Ex via {{$route['middle']}} × {{$route['via_name']}}. Both legs need a new bid check. Gold and current depth are unknown.</p>
@endif
@if($recipe = $lot['reforge'])
<p>{{$recipe['batches']}} batches after your reserve. Modelled difference from selling the inputs: {{number_format($recipe['gain'],2)}} Ex before costs.</p>
@endif
@else <p>Reference value unknown.</p> @endif
</article>
@endforeach
@if($route_review)
<section><h2>Would the same swap still be worth checking next session?</h2>
<p>{{$route_review['case']['label']}} · {{$league}} · 23:00 UTC checkpoints. The original observation fixes the route. Earlier evenings give historical context. Later evenings test how long the advantage lasted.</p>
@foreach($route_review['rows'] as $row)
<article><strong>{{$row['at']}} UTC · {{$row['day'] < 0 ? 'Historical context' : ($row['day'] === 0 ? 'Original observation' : 'Follow-up')}}</strong>
@if($row['status'] === 'Observed')
<p>Direct {{$row['direct']}} Ex · via {{$row['middle']}} Chaos: {{$row['out']}} Ex · difference {{sprintf('%+d', $row['extra'])}} Ex before costs.</p>
@else <p>{{$row['status']}}.</p> @endif
</article>
@endforeach
<p>These estimates use whole units and completed-hour volumes. Bids, gold costs and fills are unverified.</p></section>
@endif
</main></body></html>
