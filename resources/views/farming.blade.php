<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Farming journal · Wraeclast</title><link rel="stylesheet" href="/observatory.css"></head>
<body><header><a href="/observatory">Wraeclast Exchange Observatory</a><nav><a href="/stash">Stash</a><a href="/demo">Demo</a></nav></header><main><h1>Farming journal</h1>
@if($errors->any())<p role="alert">{{$errors->first()}}</p>@endif
@forelse($markets as $m)<a href="{{url('/farming').'?'.http_build_query((array)$m)}}">{{$m->league}} · {{$labels[$m->denomination]??$m->denomination}}</a> @empty<p>Ingest an observed exchange market to record runs in its denomination.</p>@endforelse
@if($market)
<h2>{{$market->league}} · play profile</h2><form method="post" action="/farming/profile">@csrf @foreach((array)$market as $key=>$value)<input type="hidden" name="{{$key}}" value="{{$value}}">@endforeach
<label>Build<input name="build" required maxlength="100" value="{{$profile->build??''}}"></label>
<label>Character level<input name="level" type="number" min="1" max="100" required value="{{$profile->level??''}}"></label>
<label>Available minutes<input name="play_minutes" type="number" min="1" max="1440" required value="{{$profile->play_minutes??''}}"></label>
<label>Accessible activities, one per line<textarea name="accessible_content" required maxlength="1024">{{implode("\n",$accessible)}}</textarea></label><button>Save profile</button></form>
@endif
@if($profile)<h2>Activities for this session</h2><p>Based on the last 30 days of your runs with this build, at your level or below. An activity qualifies after three runs when its mean duration fits your session.</p>
@forelse($options as $o)<article><strong>{{$o->content}}</strong><p>{{number_format($o->rate,2)}} {{$labels[$market->denomination]??$market->denomination}} per hour after costs · {{$o->samples}} runs · {{round($o->mean_minutes)}} minutes on average · highest recorded setup cost {{number_format($o->max_cost,2)}}</p></article>@empty<p>Insufficient matching runs for a measured recommendation.</p>@endforelse
<h2>Record a completed run</h2><p>Enter actual currency received, including completed sales, and setup costs in {{$labels[$market->denomination]??$market->denomination}}. Include travel and trading time.</p>
<form action="/farming/runs/{{$profile->id}}" method="post">@csrf<input type="hidden" name="receipt" value="{{Illuminate\Support\Str::uuid()}}"><label>Activity<select name="content">@foreach($accessible as $c)<option>{{$c}}</option>@endforeach</select></label><label>Total minutes<input type="number" min="1" max="1440" name="minutes" required></label>
<label>Currency received<input type="number" name="receipts" min="0" step="0.0001" required></label><label>Setup cost<input type="number" name="cost" min="0" step="0.0001" required></label><button>Record run</button></form>
<h2>Recent runs</h2>@foreach($runs as $r)<p>{{$r->recorded_at}} UTC · {{$r->content}} · {{$r->minutes}} min · Net {{number_format($r->receipts-$r->cost,2)}}</p>@endforeach @endif
</main></body></html>
