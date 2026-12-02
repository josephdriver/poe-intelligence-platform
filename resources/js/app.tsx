import React, {useState} from 'react';
import {createRoot} from 'react-dom/client';
import {createInertiaApp, router} from '@inertiajs/react';
import '../css/app.css';

type Quote={item:string,category:string,price:number,volume:number,observed_at:string};
type Signal=Quote & {id:number,status:string,target:number,review_at:string,strategy:string,version:string};
type Evaluation={signal_id:number,hours:number,movement:number,favourable:number,adverse:number,target_seen:boolean};
type Props={series:Record<string,Quote[]>,signals:Signal[],evaluations:Evaluation[],clock:string};
const fmt=(n:number)=>Number(n).toFixed(2);
function Chart({quotes}:{quotes:Quote[]}) {
    if(quotes.length<2) return <p>Insufficient history</p>;
    const values=quotes.map(q=>Number(q.price)), low=Math.min(...values),high=Math.max(...values);
    const points=values.map((p,i)=>[i*600/(values.length-1),84-75*(p-low)/(high-low||1)].join(',')).join(' ');
    return <svg viewBox="0 0 600 90" role="img" aria-label={'Hourly price history from '+low+' to '+high+' Ex'}><path d="M0 20H600 M0 45H600 M0 70H600" stroke="#34413a"/><polyline points={points} fill="none" stroke="#85d6ac" strokeWidth="2"/></svg>;
}
function Terminal({series,signals,evaluations,clock}:Props){
    const [page,setPage]=useState('Overview'),[selected,select]=useState<number|null>(null),[search,setSearch]=useState(''),[budget,setBudget]=useState('20'),[error,setError]=useState('');
    const active=signals.filter(s=>s.status==='Available' && Number(s.price)<=Number(budget));
    const queue=signals.filter(s=>s.status==='Queued');
    const detail=signals.find(s=>s.id===selected);
    function act(s:Signal,action:string){router.post('/signals/'+s.id+'/'+action,{}, {preserveScroll:true,onError:()=>setError('Decision could not be saved. Refresh to revalidate.')});}
    const cards=(rows:Signal[])=>rows.length?rows.map(s=><article key={s.id}><div><small>{s.category} · {s.strategy}</small><h3><button className="title" onClick={()=>select(s.id)}>{s.item}</button></h3><span>Entry ceiling {fmt(s.price)} Ex</span></div><div className="right"><strong>+{fmt(100*(s.target/s.price-1))}%</strong><small>to trailing mean</small></div></article>):<p>No opportunities match this view.</p>;
    return <><header><b>◈ &nbsp; WRAECLAST</b><span>Exchange Observatory</span><label>Synthetic replay</label></header><main><aside>{['Overview','Opportunities','Market explorer','Execution queue','Performance'].map(n=><button key={n} className={page===n?'active':''} onClick={()=>{setPage(n);select(null)}}>{n}</button>)}</aside><section><small>DEMO LEAGUE &nbsp; / &nbsp; {clock} UTC</small><h1>{detail?detail.item:page}</h1>{error&&<p role="alert">{error}</p>}
    {detail?<><button onClick={()=>select(null)}>← Back</button><h2>{detail.strategy}</h2><p>The latest synthetic hourly quote is more than 15% below its preceding 24-hour mean with at least 120 units traded.</p><Chart quotes={series[detail.item].filter(q=>q.observed_at<=detail.observed_at).slice(-48)}/><p>Entry {fmt(detail.price)} Ex · Target {fmt(detail.target)} Ex · Net profit unknown · Fill unverified</p><ol><li>Check current in-game ask and available quantity for one unit.</li><li>Skip if the ask exceeds the entry ceiling or fees erase the spread.</li><li>Manually list near the target only if bids support it. Recheck by {detail.review_at} UTC.</li></ol><p>Risk: historical turnover can disappear. Gold cost, execution time and holding period are unknown. Source: synthetic replay, strategy v{detail.version}.</p>{detail.status==='Available'?<><button onClick={()=>act(detail,'queue')}>Queue for review</button> <button onClick={()=>act(detail,'dismiss')}>Dismiss</button></>:detail.status==='Queued'?<button onClick={()=>act(detail,'release')}>Release from queue</button>:detail.status}</>:
    <>{page==='Overview'&&<><div className="metrics">{[['Available signals',active.length],['Tracked markets',Object.keys(series).length],['Queued actions',queue.length]].map(([k,v])=><div key={k}><small>{k}</small><b>{v}</b></div>)}</div><h2>Priority opportunities</h2>{cards(active)}<h2>Market pulse</h2>{Object.entries(series).slice(0,1).map(([item,qs])=><div key={item}>{item} · last 48 hours<Chart quotes={qs.slice(-48)}/></div>)}</>}
    {page==='Opportunities'&&<><label>Maximum entry (Ex) <input type="number" min="0" value={budget} onChange={e=>setBudget(e.target.value)}/></label>{cards(active)}</>}
    {page==='Execution queue'&&cards(queue)}
    {page==='Market explorer'&&<><input aria-label="Search markets" placeholder="Search commodities" value={search} onChange={e=>setSearch(e.target.value)}/>{Object.entries(series).filter(([k])=>k.toLowerCase().includes(search.toLowerCase())).map(([k,v])=><div key={k}><h2>{k} · {fmt(v[v.length-1].price)} Ex</h2><Chart quotes={v}/></div>)}</>}
    {page==='Performance'&&<><p>Hourly observations after detection. All fills are unverified. Returns are hypothetical.</p><table><thead><tr><th>Horizon</th><th>Samples</th><th>Mean movement</th><th>Target seen</th></tr></thead><tbody>{[1,6,24,72,168].map(h=>{const rows=evaluations.filter(e=>e.hours===h);return <tr key={h}><td>{h} h</td><td>{rows.length}</td><td>{rows.length?fmt(rows.reduce((n,e)=>n+Number(e.movement),0)/rows.length)+'%':'Unknown'}</td><td>{rows.filter(e=>e.target_seen).length}</td></tr>})}</tbody></table></>}
    </>}</section></main></>;
}
createInertiaApp({resolve:()=>Terminal, setup({el,App,props}){createRoot(el).render(<App {...props}/>)}});
