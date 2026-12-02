import React, { useState } from "react";
import { createRoot } from "react-dom/client";
import { createInertiaApp, router } from "@inertiajs/react";
import "../css/app.css";

type Quote = {
    item: string;
    category: string;
    price: number;
    volume: number;
    observed_at: string;
};
type Signal = Quote & {
    id: number;
    status: string;
    target: number;
    review_at: string;
    strategy: string;
    reason?: string;
    url?: string;
    version: string;
};
type Evaluation = {
    signal_id: number;
    hours: number;
    movement: number;
    favourable: number;
    adverse: number;
    target_seen: boolean;
};
type Trade = { signal_id: number; side: string; amount: number };
type Account = {
    cash: number;
    max_entry: number;
    max_committed: number;
    level: number;
};
type Note = {
    id: number;
    title: string;
    item: string;
    evidence: string;
    published_at: string;
    source: string;
};
type Props = {
    statistics: Record<
        string,
        {
            change: number | null;
            mean: number | null;
            volatility: number | null;
        }
    >;
    research: {
        craft: {
            cost: number;
            gross: number;
            net: number;
            variance: number;
            loss_probability: number;
        };
        routes: { path: string[]; gross_after_slippage: number }[];
    };
    alerts: {
        id: number;
        title: string;
        reason: string;
        capital: number;
        profit: null;
        risk: string;
        expires: string;
    }[];
    intelligence: Note[];
    account: Account;
    trades: Trade[];
    series: Record<string, Quote[]>;
    signals: Signal[];
    evaluations: Evaluation[];
    clock: string;
};
const fmt = (n: number) => Number(n).toFixed(2);
function Chart({ quotes }: { quotes: Quote[] }) {
    if (quotes.length < 2) return <p>Insufficient history</p>;
    const values = quotes.map((q) => Number(q.price)),
        low = Math.min(...values),
        high = Math.max(...values);
    const points = values
        .map((p, i) =>
            [
                (i * 600) / (values.length - 1),
                84 - (75 * (p - low)) / (high - low || 1),
            ].join(","),
        )
        .join(" ");
    return (
        <svg
            viewBox="0 0 600 90"
            role="img"
            aria-label={
                "Hourly price history from " + low + " to " + high + " Ex"
            }
        >
            <path d="M0 20H600 M0 45H600 M0 70H600" stroke="#34413a" />
            <polyline
                points={points}
                fill="none"
                stroke="#85d6ac"
                strokeWidth="2"
            />
        </svg>
    );
}
function Terminal({
    series,
    signals,
    evaluations,
    clock,
    account,
    trades,
    intelligence,
    statistics,
    research,
    alerts,
}: Props) {
    const [page, setPage] = useState("Overview"),
        [selected, select] = useState<number | null>(
            () =>
                Number(new URLSearchParams(location.search).get("signal")) ||
                null,
        ),
        [search, setSearch] = useState(""),
        [budget, setBudget] = useState(String(account.max_entry)),
        [error, setError] = useState("");
    const [amount, setAmount] = useState(""),
        [prefs, setPrefs] = useState(account);
    const reserved = signals
        .filter((s) => s.status === "Queued")
        .reduce((n, s) => n + Number(s.price), 0);
    const basis = (id: number) =>
        Number(
            trades.find((t) => t.signal_id === id && t.side === "buy")
                ?.amount ?? 0,
        );
    const open = signals.filter((s) => s.status === "Executed");
    const invested = open.reduce((n, s) => n + basis(s.id), 0);
    const mark = (s: Signal) => Number(series[s.item].at(-1)?.price ?? s.price);
    const realised = trades
        .filter((t) => t.side === "sell")
        .reduce((n, t) => n + Number(t.amount) - basis(t.signal_id), 0);
    const active = signals.filter(
        (s) =>
            s.status === "Available" &&
            Number(s.price) <=
                Math.min(
                    Number(budget),
                    account.max_entry,
                    account.cash - reserved,
                    account.max_committed - reserved - invested,
                ),
    );
    const queue = signals.filter((s) => s.status === "Queued");
    const detail = signals.find((s) => s.id === selected);
    function act(s: Signal, action: string) {
        router.post(
            "/signals/" + s.id + "/" + action,
            {},
            {
                preserveScroll: true,
                onError: () =>
                    setError(
                        "Decision could not be saved. Refresh to revalidate.",
                    ),
            },
        );
    }
    const cards = (rows: Signal[]) =>
        rows.length ? (
            rows.map((s) => (
                <article key={s.id}>
                    <div>
                        <small>
                            {s.category} · {s.strategy}
                        </small>
                        <h3>
                            <button
                                className="title"
                                onClick={() => select(s.id)}
                            >
                                {s.item}
                            </button>
                        </h3>
                        <span>Entry ceiling {fmt(s.price)} Ex</span>
                    </div>
                    <div className="right">
                        <strong>+{fmt(100 * (s.target / s.price - 1))}%</strong>
                        <small>to trailing mean</small>
                    </div>
                </article>
            ))
        ) : (
            <p>No opportunities match this view.</p>
        );
    return (
        <>
            <header>
                <b>◈ &nbsp; WRAECLAST</b>
                <span>Exchange Observatory</span>
                <label>Synthetic replay</label>
            </header>
            <main>
                <aside>
                    <a href="/stash">Personal stash</a>
                    <a href="/observatory">Observed markets ↗</a>
                    {[
                        "Overview",
                        "Opportunities",
                        "Market explorer",
                        "Intelligence",
                        "Execution queue",
                        "Portfolio",
                        "Performance",
                        "Research models",
                        "Alerts",
                        "Settings",
                    ].map((n) => (
                        <button
                            key={n}
                            className={page === n ? "active" : ""}
                            onClick={() => {
                                setPage(n);
                                select(null);
                            }}
                        >
                            {n}
                        </button>
                    ))}
                </aside>
                <section>
                    <small>DEMO LEAGUE &nbsp; / &nbsp; {clock} UTC</small>
                    <h1>{detail ? detail.item : page}</h1>
                    {error && <p role="alert">{error}</p>}
                    {detail ? (
                        <>
                            <button onClick={() => select(null)}>← Back</button>
                            <h2>{detail.strategy}</h2>
                            {detail.reason && (
                                <blockquote>
                                    {detail.reason}{" "}
                                    <a href={detail.url}>
                                        Read source evidence
                                    </a>
                                </blockquote>
                            )}
                            <p>
                                The latest synthetic hourly quote is more than
                                15% below its preceding 24-hour mean with at
                                least 120 units traded.
                            </p>
                            <Chart
                                quotes={series[detail.item]
                                    .filter(
                                        (q) =>
                                            q.observed_at <= detail.observed_at,
                                    )
                                    .slice(-48)}
                            />
                            <p>
                                Entry {fmt(detail.price)} Ex · Target{" "}
                                {fmt(detail.target)} Ex · Net profit unknown ·
                                Fill unverified
                            </p>
                            <ol>
                                <li>
                                    Check current in-game ask and available
                                    quantity for one unit.
                                </li>
                                <li>
                                    Skip if the ask exceeds the entry ceiling or
                                    fees erase the spread.
                                </li>
                                <li>
                                    Manually list near the target only if bids
                                    support it. Recheck by {detail.review_at}{" "}
                                    UTC.
                                </li>
                            </ol>
                            <p>
                                Risk: historical turnover can disappear. Gold
                                cost, execution time and holding period are
                                unknown. Source: synthetic replay, strategy v
                                {detail.version}.
                            </p>
                            {detail.status === "Available" ? (
                                <>
                                    <button
                                        onClick={() => act(detail, "queue")}
                                    >
                                        Queue for review
                                    </button>{" "}
                                    <button
                                        onClick={() => act(detail, "dismiss")}
                                    >
                                        Dismiss
                                    </button>
                                </>
                            ) : detail.status === "Queued" ? (
                                <button onClick={() => act(detail, "release")}>
                                    Release from queue
                                </button>
                            ) : (
                                detail.status
                            )}
                            {["Queued", "Executed"].includes(detail.status) && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post(
                                            "/record/" + detail.id,
                                            {
                                                side:
                                                    detail.status === "Queued"
                                                        ? "buy"
                                                        : "sell",
                                                amount,
                                            },
                                            { onSuccess: () => setAmount("") },
                                        );
                                    }}
                                >
                                    <label>
                                        Manual{" "}
                                        {detail.status === "Queued"
                                            ? "purchase cost"
                                            : "sale proceeds"}{" "}
                                        for one unit (Ex){" "}
                                        <input
                                            required
                                            min="0.0001"
                                            step="0.0001"
                                            max={
                                                detail.status === "Queued"
                                                    ? detail.price
                                                    : 1000000
                                            }
                                            type="number"
                                            value={amount}
                                            onChange={(e) =>
                                                setAmount(e.target.value)
                                            }
                                        />
                                    </label>
                                    <button>Record fill</button>
                                </form>
                            )}
                        </>
                    ) : (
                        <>
                            {page === "Overview" && (
                                <>
                                    <div className="metrics">
                                        {[
                                            [
                                                "Available signals",
                                                active.length,
                                            ],
                                            [
                                                "Tracked markets",
                                                Object.keys(series).length,
                                            ],
                                            ["Queued actions", queue.length],
                                            [
                                                "Available Ex",
                                                fmt(account.cash - reserved),
                                            ],
                                            [
                                                "Portfolio Ex",
                                                fmt(
                                                    Number(account.cash) +
                                                        open.reduce(
                                                            (n, s) =>
                                                                n + mark(s),
                                                            0,
                                                        ),
                                                ),
                                            ],
                                        ].map(([k, v]) => (
                                            <div key={k}>
                                                <small>{k}</small>
                                                <b>{v}</b>
                                            </div>
                                        ))}
                                    </div>
                                    <h2>Priority opportunities</h2>
                                    {cards(active)}
                                    <h2>Market pulse</h2>
                                    {Object.entries(series)
                                        .slice(0, 1)
                                        .map(([item, qs]) => (
                                            <div key={item}>
                                                {item} · last 48 hours
                                                <Chart quotes={qs.slice(-48)} />
                                            </div>
                                        ))}
                                </>
                            )}
                            {page === "Opportunities" && (
                                <>
                                    <label>
                                        Maximum entry (Ex){" "}
                                        <input
                                            type="number"
                                            min="0"
                                            value={budget}
                                            onChange={(e) =>
                                                setBudget(e.target.value)
                                            }
                                        />
                                    </label>
                                    {cards(active)}
                                </>
                            )}
                            {page === "Execution queue" && cards(queue)}
                            {page === "Market explorer" && (
                                <>
                                    <input
                                        aria-label="Search markets"
                                        placeholder="Search commodities"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                    />
                                    {Object.entries(series)
                                        .filter(([k]) =>
                                            k
                                                .toLowerCase()
                                                .includes(search.toLowerCase()),
                                        )
                                        .map(([k, v]) => (
                                            <div key={k}>
                                                <h2>
                                                    {k} ·{" "}
                                                    {fmt(v[v.length - 1].price)}{" "}
                                                    Ex
                                                </h2>
                                                <p>
                                                    24h change{" "}
                                                    {fmt(
                                                        statistics[k].change ??
                                                            0,
                                                    )}
                                                    % · Mean{" "}
                                                    {fmt(
                                                        statistics[k].mean ?? 0,
                                                    )}{" "}
                                                    Ex · Hourly log-return
                                                    volatility{" "}
                                                    {fmt(
                                                        statistics[k]
                                                            .volatility ?? 0,
                                                    )}
                                                    %
                                                </p>
                                                <Chart quotes={v} />
                                            </div>
                                        ))}
                                </>
                            )}
                            {page === "Intelligence" &&
                                intelligence.map((n) => (
                                    <div key={n.id}>
                                        <small>
                                            {n.source} · {n.published_at} UTC
                                        </small>
                                        <h2>{n.title}</h2>
                                        <p>{n.evidence}</p>
                                        <h3>Related market signals</h3>
                                        {cards(
                                            signals.filter(
                                                (s) =>
                                                    s.item === n.item &&
                                                    s.status === "Available",
                                            ),
                                        )}
                                    </div>
                                ))}
                            {page === "Portfolio" && (
                                <>
                                    <div className="metrics">
                                        {[
                                            ["Cash", account.cash],
                                            ["Reserved", reserved],
                                            ["Realised P&L", realised],
                                            [
                                                "Unrealised P&L",
                                                open.reduce(
                                                    (n, s) =>
                                                        n +
                                                        mark(s) -
                                                        basis(s.id),
                                                    0,
                                                ),
                                            ],
                                        ].map(([k, v]) => (
                                            <div key={k}>
                                                <small>{k}</small>
                                                <b>{fmt(Number(v))}</b>
                                            </div>
                                        ))}
                                    </div>
                                    <h2>Open positions</h2>
                                    {cards(open)}
                                    <h2>Manual ledger</h2>
                                    {trades.length ? (
                                        trades.map((t) => (
                                            <p key={t.signal_id + t.side}>
                                                {t.side} ·{" "}
                                                {
                                                    signals.find(
                                                        (s) =>
                                                            s.id ===
                                                            t.signal_id,
                                                    )?.item
                                                }{" "}
                                                · {fmt(t.amount)} Ex
                                            </p>
                                        ))
                                    ) : (
                                        <p>No fills recorded.</p>
                                    )}
                                </>
                            )}
                            {page === "Settings" && (
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        router.post("/preferences", {
                                            max_entry: prefs.max_entry,
                                            max_committed: prefs.max_committed,
                                            level: prefs.level,
                                            ...(prefs.cash !== account.cash
                                                ? { cash: prefs.cash }
                                                : {}),
                                        });
                                    }}
                                >
                                    {(
                                        [
                                            "max_entry",
                                            "max_committed",
                                            "level",
                                            "cash",
                                        ] as const
                                    ).map((key, i) => (
                                        <p key={key}>
                                            <label>
                                                {
                                                    [
                                                        "Maximum entry (Ex)",
                                                        "Maximum committed (Ex)",
                                                        "Character level",
                                                        "Available cash balance (Ex)",
                                                    ][i]
                                                }{" "}
                                                <input
                                                    type="number"
                                                    required
                                                    min={
                                                        key === "level" ? 1 : 0
                                                    }
                                                    max={
                                                        key === "level"
                                                            ? 100
                                                            : 1000000
                                                    }
                                                    step={
                                                        key === "level"
                                                            ? 1
                                                            : 0.01
                                                    }
                                                    value={prefs[key]}
                                                    onChange={(e) =>
                                                        setPrefs({
                                                            ...prefs,
                                                            [key]: Number(
                                                                e.target.value,
                                                            ),
                                                        })
                                                    }
                                                />
                                            </label>
                                        </p>
                                    ))}
                                    <button>Save preferences</button>
                                </form>
                            )}
                            {page === "Alerts" && (
                                <>
                                    <h2>Local notification preview</h2>
                                    {alerts.length === 0 && (
                                        <p>No available signals.</p>
                                    )}
                                    {alerts.map((a) => (
                                        <article key={a.id}>
                                            <div>
                                                <small>
                                                    Synthetic · Local only
                                                </small>
                                                <h3>{a.title}</h3>
                                                <p>{a.reason}</p>
                                                <p>
                                                    {fmt(a.capital)} Ex required
                                                    · Net profit unknown ·
                                                    Review by {a.expires} UTC
                                                </p>
                                                <p>{a.risk}</p>
                                                <button
                                                    onClick={() => select(a.id)}
                                                >
                                                    Review evidence and actions
                                                </button>
                                            </div>
                                        </article>
                                    ))}
                                </>
                            )}
                            {page === "Research models" && (
                                <>
                                    <h2>Craft outcome distribution</h2>
                                    <p>
                                        Synthetic recipe. Cost 5 Ex. Two equally
                                        likely outcomes valued at 2 and 12 Ex,
                                        including salvage.
                                    </p>
                                    <p>
                                        Expected net {fmt(research.craft.net)}{" "}
                                        Ex · Variance{" "}
                                        {fmt(research.craft.variance)} Ex² ·
                                        Loss probability{" "}
                                        {100 * research.craft.loss_probability}%
                                    </p>
                                    <h2>Conversion candidates</h2>
                                    {research.routes.map((r) => (
                                        <p key={r.path.join("-")}>
                                            {r.path.join(" → ")} · Spend 5 Ex ·
                                            Receive{" "}
                                            {fmt(r.gross_after_slippage)} Ex
                                            after assumed slippage. Gold and
                                            fill availability unknown.
                                        </p>
                                    ))}
                                </>
                            )}
                            {page === "Performance" && (
                                <>
                                    <p>
                                        Hourly observations after detection. All
                                        fills are unverified. Returns are
                                        hypothetical.
                                    </p>
                                    <div className="performance-scroll" role="region" tabIndex={0} aria-label="Paper performance by horizon"><table>
                                        <thead>
                                            <tr>
                                                <th>Horizon</th>
                                                <th>Samples</th>
                                                <th>Mean movement</th>
                                                <th>Target seen</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {[1, 6, 24, 72, 168].map((h) => {
                                                const rows = evaluations.filter(
                                                    (e) => e.hours === h,
                                                );
                                                return (
                                                    <tr key={h}>
                                                        <td>{h} h</td>
                                                        <td>{rows.length}</td>
                                                        <td>
                                                            {rows.length
                                                                ? fmt(
                                                                      rows.reduce(
                                                                          (
                                                                              n,
                                                                              e,
                                                                          ) =>
                                                                              n +
                                                                              Number(
                                                                                  e.movement,
                                                                              ),
                                                                          0,
                                                                      ) /
                                                                          rows.length,
                                                                  ) + "%"
                                                                : "Unknown"}
                                                        </td>
                                                        <td>
                                                            {
                                                                rows.filter(
                                                                    (e) =>
                                                                        e.target_seen,
                                                                ).length
                                                            }
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table></div>
                                </>
                            )}
                        </>
                    )}
                </section>
            </main>
        </>
    );
}
createInertiaApp({
    resolve: () => Terminal,
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
