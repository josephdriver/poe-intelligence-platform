<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Observed markets · Wraeclast</title><link rel="stylesheet" href="/observatory.css"></head><body>
<header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/stash">Personal stash</a><a href="/farming">Farming journal</a><a href="/operations">System health</a><a href="/demo">Synthetic demo</a></nav></header>
<main><h1>Observed markets</h1>@if($errors->any())<p role="alert">{{$errors->first()}}</p>@endif<nav aria-label="Markets" class="market-links">
@forelse($markets as $m)<a @if($m===$market) aria-current="page" @endif href="{{url('/observatory').'?'.http_build_query((array)$m)}}">{{$m->league}} · {{$m->source}} · {{$labels[$m->denomination] ?? $m->denomination}}</a>  @empty <p>No observed market snapshots have been imported.</p> @endforelse</nav>
@if($market)<h2>{{$market->league}} · priority review</h2>
@if($market->source==='ggg-hourly')
@if(!$wallet)<p>Enter your currency balance and spending limits under Capital settings to rank by affordability.</p>@endif
<div class="priority-grid">@forelse($brief as $b)<article><strong>{{$labels[$b['item']] ?? $b['item']}}</strong><span class="price">{{number_format($b['price'],3)}} {{$unit}}</span> {{number_format($b['gap'],1)}}% gap to the historical reference
<p>{{$b['strategy']}} · {{number_format($b['volume'])}} units traded in the detection hour · @if($b['affordable']===null)Budget unknown @elseif($b['affordable'])Within budget @else Above budget @endif</p>
<a href="/opportunities/{{$b['id']}}">Review calculation and instructions</a></article>@empty<p>No current signals meet the entry and freshness checks.</p>@endforelse</div>
@endif<h2>Price history</h2><form method="get">@foreach((array)$market as $k=>$v)<input type="hidden" name="{{$k}}" value="{{$v}}">@endforeach<label>Commodity <select name="item">@foreach($items as $i)<option value="{{$i}}" @selected($i===$history->last()?->item)>{{$labels[$i] ?? $i}}</option>@endforeach</select></label> <button>Show history</button></form>
@if($history->isNotEmpty())<p>{{ $history->last()->price }} {{$unit}} · {{ $history->last()->observed_at }} UTC · {{ $history->count() }} observations</p>
@if($history->count()>1)
@php
    $low=$history->min('price'); $high=$history->max('price'); $range=max(0.00000001,$high-$low);
    $first=strtotime($history->first()->observed_at.' UTC'); $last=strtotime($history->last()->observed_at.' UTC');
    $path=''; $previous=null; $points=[];
    foreach ($history as $q) {
        $t=strtotime($q->observed_at.' UTC');
        $x=round(600*($t-$first)/max(1,$last-$first),2); $y=round(75-65*($q->price-$low)/$range,2);
        $path.=($previous===null || ($market->source==='ggg-hourly' && $t-$previous>3600)?'M':'L').$x.' '.$y.' ';
        $points[]=[$x,$y]; $previous=$t;
    }
@endphp
<figure class="chart"><svg viewBox="-3 0 606 84" role="img" aria-label="Historical price range {{$low}} to {{$high}} {{$unit}}">
<path d="M0 10H600 M0 42H600 M0 75H600" stroke="#34483e"/><path d="{{$path}}" fill="none" stroke="#94dfae" stroke-width="2"/>
@foreach($points as [$x,$y])<circle cx="{{$x}}" cy="{{$y}}" r="1.4" fill="#94dfae"/>@endforeach</svg>
<figcaption><span>{{gmdate('M j H:i',$first)}} – {{gmdate('M j H:i',$last)}} UTC</span><span>Low {{number_format($low,3)}} · High {{number_format($high,3)}} {{$unit}}</span></figcaption></figure>
@else<p>One snapshot is available. A price trend requires another observation.</p>@endif @endif
@if($market->source==='ggg-hourly')
<details @if(!$wallet) open @endif><summary>Capital settings · {{$unit}}</summary><form action="/observatory/wallet" method="post">@csrf @foreach((array)$market as $k=>$v)<input type="hidden" name="{{$k}}" value="{{$v}}">@endforeach @foreach(['cash'=>'Cash balance','max_entry'=>'Maximum entry','max_committed'=>'Maximum committed'] as $k=>$label)<label>{{$label}} <input type="number" min="0" step="0.0001" required name="{{$k}}" value="{{$wallet?->$k ?? 0}}"></label>@endforeach <button>Save</button></form></details>@endif
@if($summary)<section aria-label="Portfolio"><h2>Portfolio · {{$unit}}</h2><p>Marked value {{number_format($summary['portfolio'],2)}} · Cash {{number_format($wallet->cash,2)}} · Reserved {{number_format($summary['reserved'],2)}} · Maximum new entry {{number_format($summary['entry_limit'],2)}}</p><p>Realised P&amp;L with known cost {{number_format($summary['known_realised'],2)}} · {{$summary['unknown_cost_sales']}} sales with unknown cost.</p></section>@endif
<h2>Research candidates</h2>@forelse($signals as $s)<article id="signal-{{$s->id}}"><strong><a href="/opportunities/{{$s->id}}">{{$labels[$s->item] ?? $s->item}} · {{$s->strategy}}</a></strong><p>{{$s->reason ?? 'Current observation crossed the historical discount and turnover thresholds.'}}</p><p>One-unit entry ceiling {{number_format($s->price,4)}} {{$unit}} · Comparison value {{number_format($s->target,4)}} {{$unit}} · {{number_format(100*($s->target/$s->price-1),1)}}% gap</p>
@if($market->source==='ggg-hourly')<details><summary>Manual verification and exit</summary><ol><li>Find the item in the in-game exchange. Confirm available quantity and an ask at or below the entry ceiling.</li><li>Check the opposing bid, gold cost and spread. Skip if the available margin cannot cover those costs.</li><li>Recheck by {{$s->review_at}} UTC. Exit only at a manually confirmed bid. The comparison value is historical.</li></ol><a href="https://web.poecdn.com/api/currency-exchange/poe2/{{strtotime($s->observed_at.' UTC')-3600}}">Official hourly digest</a></details>@endif
<small>{{$s->observed_at}} UTC · {{$s->status}} · {{$s->risk ?? 'Delayed prices. Fill and net profit unknown.'}}</small>
@if(in_array($s->status,['Under validation','Available','Queued'])) @foreach($s->status==='Queued'?['release']:['queue','dismiss'] as $action)<form method="post" action="/signals/{{$s->id}}/{{$action}}">@csrf <button @disabled($action==='queue' && (!$summary || $s->price>$summary['entry_limit']))>{{ucfirst($action)}}</button></form>@endforeach @endif
@if(in_array($s->status,['Queued','Executed']))<form method="post" action="/record/{{$s->id}}">@csrf<input type="hidden" name="side" value="{{$s->status==='Queued'?'buy':'sell'}}"><label>Manually confirmed one-unit fill <input required type="number" name="amount" min="0.0001" step="0.0001"></label><button>Record</button></form>@endif
@if($s->url)<p><a href="{{$s->url}}">Source evidence</a></p>@endif</article>@empty<p>No qualifying signals.</p>@endforelse
@if($signals->previousPageUrl())<a href="{{$signals->previousPageUrl()}}">Previous</a>@endif @if($signals->nextPageUrl())<a href="{{$signals->nextPageUrl()}}">Next</a>@endif @endif
@if($market && $market->source==='ggg-hourly')<h2 id="conversion">Currency conversion scenarios</h2>
<p>Compare two- and three-leg cycles among seven currencies using the same completed hour. Each leg rounds down to whole units and caps size at that hour’s traded quantity. Check current bids, ask sizes and gold in game.</p>
<form method="get" action="#conversion">@foreach((array)$market as $k=>$v)<input type="hidden" name="{{$k}}" value="{{$v}}">@endforeach<label>Starting {{$unit}}<input name="route_capital" required type="number" min="1" max="1000000" value="{{$routeCapital}}"></label><label>Assumed slippage per leg (%)<input name="route_slippage" required type="number" min="0" max="99" step="0.01" value="{{$routeSlippage}}"></label><button>Calculate routes</button></form>
@forelse($conversions as $route)<article><strong>{{implode(' → ',array_map(fn($id)=>$labels[$id]??$id,$route['path']))}}</strong><p>Historical scenario returns {{$route['gross_after_slippage']}} {{$unit}} on {{$routeCapital}} starting units. Gold, lot sizes, available depth and net profit are unknown.</p></article>@empty<p>No positive whole-unit routes at these assumptions.</p>@endforelse @endif
@if($crafts)<h2>Liquid Emotion reforging</h2>
<p>With the Reforging Bench unlocked, three identical regular emotions can produce one of the next tier. Prices below are traded averages from {{$crafts[0]['at']}} UTC. Check the ask for three inputs, the buyer’s bid and gold before crafting.</p>
@foreach($crafts as $c)<details><summary>3 × {{$labels[$c['input']] ?? $c['input']}} → {{$labels[$c['output']] ?? $c['output']}} · {{number_format($c['margin'],3)}} {{$unit}} before costs</summary>
<p>Input outlay {{number_format($c['cost'],3)}} · Output valuation {{number_format($c['value'],3)}} · Break-even sale price {{number_format($c['cost'],3)}} plus costs. Sale proceeds and time to fill are unknown.</p></details>@endforeach
<p><a href="https://mobalytics.gg/poe-2/guides/distilled-emotions">Recipe and bench requirements</a></p>@endif
<h2>Community evidence</h2>@forelse($content as $c)<article><a href="{{$c->url}}">{{$c->title}}</a><p>{{$c->creator}} · {{$c->published_at}} UTC</p></article>@empty<p>No community evidence discovered.</p>@endforelse<h2>Paper outcomes by source</h2><p>Target touches and subsequent movement, conditional on complete hourly observations. Fills are unverified.</p>@foreach($results as $r)<details><summary>{{$r->league}} · {{$r->source}} · {{$r->origin}} · {{$r->strategy}} v{{$r->version}} · {{$r->hours}} hours</summary><p>{{$r->hits}} target touches in {{$r->samples}} observations · {{number_format($r->mean_move,2)}}% average movement · {{number_format($r->adverse,2)}}% average adverse excursion. @if($r->priced_entries){{$r->within_limit}} of {{$r->priced_entries}} reference prices were within the entry limit.@endif</p></details>@endforeach
<h2>Market ingestion health</h2>@foreach($runs as $r)<p>{{$r->checked_at}} UTC · {{$r->provider}} · {{$r->result}} · {{$r->inserted}} new quotes</p>@endforeach</main></body></html>
