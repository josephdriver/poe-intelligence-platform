<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Plan a drop · Wraeclast</title><link rel="stylesheet" href="/observatory.css"></head><body>
<header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/markets">Find another drop</a><a href="/stash">Personal stash</a></nav></header>
<main>@php($name=$labels[$quote->item] ?? $quote->item) @php($unit=$labels[$quote->denomination] ?? $quote->denomination)
<p>{{$quote->league}} · {{$lot?'Recorded holding':'Drop planner'}}</p><h1>{{$name}}</h1>
<form method="get">@if($lot)<input type="hidden" name="lot" value="{{$lot->id}}">@endif<label>Units owned<input type="number" name="units" min="1" max="{{$lot?->remaining ?? 1000000}}" value="{{$units}}" required></label><label>Keep for my build or next upgrade<input type="number" name="keep" min="0" max="{{$lot?->remaining ?? 1000000}}" value="{{$keep}}" required></label>
@if(str_starts_with($quote->item,'Metadata/Items/Currency/DistilledEmotion'))<label><input type="checkbox" name="bench" value="1" @checked($bench)>I have unlocked the Reforging Bench</label>@endif<button>Compare my options</button></form>
@if(!$free)<h2>Keep this drop</h2><p>All {{$units}} units are reserved. No sale or transformation is needed.</p>
@else<h2>Sell {{$free}} · keep {{$keep}}</h2><p>Reference value for the unreserved units: {{number_format($plan['value'],4)}} {{$unit}} at {{$plan['mark']->observed_at}} UTC. @unless($plan['fresh'])Stale or historical reference. Check a fresh quote before acting.@endunless</p>
@if($quote->source==='ninja-unique')<p>This estimate is backed by {{$plan['mark']->listing_count ?? 'unknown'}} listings. Check your item's rolls, sockets, variant and corruption against comparable offers. If equipping it would save a planned upgrade, compare that saving with the net amount you could sell it for.</p>
@else<p>Check the bid for the full unreserved quantity and the gold required. Keep the drop if the available proceeds are worth less to you than using it.</p>@endif
<a href="{{$history}}">Inspect this item's price history</a>
@if($recipe=$plan['reforge'])<h2>Reforge from owned materials</h2>
@if(!$bench)<p>Requires the Reforging Bench. Confirm your unlock above before considering this option.</p>
@elseif(!$recipe['batches'])<p>A batch needs three identical units. You are {{3-$free}} short after your reserve.</p>
@else<p>Use {{3*$recipe['batches']}} × {{$name}} for {{$recipe['batches']}} × {{$labels[$recipe['output']] ?? $recipe['output']}}. Keep {{$recipe['left']}} extra input units alongside your reserve.</p>
<p>Difference against selling those inputs directly: {{number_format($recipe['gain'],4)}} {{$unit}} before costs.
Each output must sell above {{number_format($recipe['break_even'],4)}} {{$unit}} plus incremental costs to beat the input valuation. Check the bids on both sides before consuming the items.</p>@endif @endif
@if($quote->source==='ggg-hourly')<h2>Exchange what you own</h2>
@forelse($plan['routes'] as $route)<article><strong>{{$name}} → {{$labels[$route['via']] ?? $route['via']}} → {{$unit}}</strong>
<p>The same completed hour valued {{$free}} inputs at {{$plan['direct']}} {{$unit}} directly, or {{$route['out']}} via {{$route['middle']}} intermediate units. Historical advantage before costs: {{$route['extra']}} {{$unit}}. Both legs require manual checks for actual bid, quantity and gold. If the second quote moves, you can be left holding the intermediate currency.</p></article>
@empty<p>No two-step route showed an advantage for this quantity with the available same-hour data.</p>@endforelse @endif
<h2>After a sale</h2><p>Use the net currency you actually received, set aside your next upgrade budget, and compare what the remainder can buy. The estimated sale value has not been credited to your wallet.</p>
@if($currencyQuote)<a href="/drops/{{$currencyQuote}}">Compare exchanges for the {{$unit}} proceeds</a> · @endif
@if($quote->source==='ggg-hourly')<form method="get" action="#redeploy">
@foreach(['lot'=>$lot?->id,'units'=>$units,'keep'=>$keep,'bench'=>(int)$bench] as $k=>$v)@if($v!==null)<input type="hidden" name="{{$k}}" value="{{$v}}">@endif @endforeach
<label>Confirmed spendable {{$unit}} in hand<input type="number" step="any" min="0" name="cash" value="{{$cash}}" required></label><label>Reserve for my next upgrade<input type="number" step="any" min="0" name="save" value="{{$save}}" required></label><button>Find affordable next steps</button></form>
<div id="redeploy">@if($limit!==null)<p>Maximum one-unit entry {{number_format($limit,4)}} {{$unit}} after your reserve and any existing wallet limits. Compare one candidate at a time.</p>
@forelse($ideas as $idea)<article><a href="/opportunities/{{$idea['id']}}">{{$labels[$idea['item']] ?? $idea['item']}}</a><p>{{$idea['strategy']}} · entry ceiling {{number_format($idea['price'],4)}} {{$unit}} · review by {{$idea['expiry']}} UTC. Confirm an available ask and exit bid before committing.</p></article>@empty<p>Keep the currency available. No current qualifying entry fits these constraints.</p>@endforelse @endif</div>@endif
<a href="{{url('/daily').'?'.http_build_query(['league'=>$quote->league])}}">Review bulk markets and gear budgets</a>
@endif</main></body></html>
