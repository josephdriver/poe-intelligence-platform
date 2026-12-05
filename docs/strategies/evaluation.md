# Strategy evidence and evaluation
**Discount with turnover v1** compares a price with the mean of 24 preceding hourly observations. The default entry filter requires a discount above 15% and at least 120 units of reported turnover. Missing hours preclude a GGG signal. Volume thresholds need calibration per asset. Ranking in the demo is descending target-to-entry ratio, subject to wallet limits. The target is a historical baseline.

**Cross-market valuation gap v1** compares the Exalted market quote with the same archive row’s Divine market valuation converted to Exalted units. A gap of 15% or more produces a retrospective candidate. It is expired on import. Provider filtering and unknown spreads prevent a profitability inference.

**Corroborated item mention v1** requires a source discovered by evaluation time, published within 48 hours, and a discount signal on the same item with a quote within two hours. A release note may describe a planner bug fix. The cited excerpt is a research lead.

**Paper outcomes** use subsequent complete hourly windows. Movement is the percentage change from the detection price. Excursions include the zero baseline. A target touch measures an observed price at or above the target. A missing hour leaves the interval unscored. The explorer groups observations by source, strategy version and horizon. Capital and realised P&L use only manual fills.

Production detection now records the time a digest was processed. Retrospective research uses the historical hour boundary. For an intra-hour decision, the evaluator waits for the first complete hour beginning after detection, records its observed price and compares it with the entry ceiling. Horizons run forward from that reference. A target touch measures price movement even when the entry condition was missed. It never establishes a fill. Performance is grouped by league, data provider, decision origin, strategy version and horizon.

**Conversion scenarios** use both traded quantities from the same official hourly digest. Every captured exchange pair with positive traded quantities forms directed reciprocal edges. Existing historical hours imported before full-pair capture can have partial graph coverage. A path can take up to three exchanges. Slippage applies per leg, amounts round down to whole units, and input size cannot exceed the observed traded units on a leg. The comparison assumes that historical ratios are available simultaneously. It reports gross scenario proceeds and leaves gold, current market depth and net profit unknown.

**Owned holding review** requires a GGG observation within two hours, at least 18 previous hourly volumes in the preceding day, a price at least 15% above its historical median and volume at least 1.5 times its median. A review asks the owner to check a bid for stock already held. The owner supplies the quantity and net proceeds of each completed sale.

**Farming journal** groups measured personal runs by market and activity. At least three comparable runs are needed before ranking. The rate is aggregate proceeds less setup costs divided by total time, so unsuccessful and unusually long runs count. Profile constraints determine which results can be shown.

## Runes of Aldur replay · 3–11 July 2026
The collector imported 200 consecutive official market hours (114,082 individual Exalted-denominated prices). Discount with turnover v1 generated 8,844 retrospective decisions. The denominator is the number of decisions with a complete price path at each horizon.

|Horizon|Complete paths|Historical target reached|
|---|---:|---:|
|1 hour|8,792|1,559|
|6 hours|8,550|5,254|
|24 hours|7,603|6,712|
|72 hours|5,447|5,073|
|168 hours|469|437|

The same item can generate decisions in adjacent hours. These observations overlap, and the seven-day result describes a smaller, earlier cohort of continuously traded items. A target touch can occur at any hourly average during the horizon. Executable entry, sale price, size, gold and realised profit remain unknown. Keep this window separate from prospective validation.

**Build dependency watch v1.** Scope each observation to league, build archetype, item variant, provider and denomination. Count distinct named authors in consecutive seven-day publication windows. Growing coverage requires at least two authors on two publishers in the recent window and a larger author count than in the preceding window. Sustained coverage requires two authors on two publishers in each window. For a potential entry, growing coverage must coincide with a price move between −15% and +5%, or sustained coverage with a 5–15% pullback. Compare with the most recent mark 18–30 hours before the latest mark. Require at least 120 traded units in a GGG hour or five listings in a unique snapshot. Those quantities describe different markets. These thresholds are initial screening assumptions. Editorial adoption and actual player usage can diverge.

For an existing holding, broad recent coverage and a price rise of at least 10% prompt a bid check. A session brief surfaces at most two such reviews. Keep units needed for the owner's build. Eligible entry hypotheses freeze the detection quote and cited evidence. The 24-hour evaluation records the first reference observation due at or after detection plus 24 hours, allowing two additional hours for exchange prices or six for uniques. An uncovered window remains unknown. A revised publisher feed can withdraw automatic dependencies without removing earlier prediction evidence.

The same first-available observation rule is evaluated independently at 72 hours to cover longer gaps between sessions. Expired or withdrawn guides leave their original citations intact in paper follow-up. Neither horizon assumes a fill.

### Ordered entry and exit comparison

On a GGG opportunity, the 24- and 72-hour windows begin at the recorded decision time. Only complete hours beginning at or after that time qualify. The first one-unit price at or below both the recorded ceiling and the decision-time wallet limit can open a paper position before its review deadline. A target in a strictly later hour closes it. A complete window with an open position uses the last completed hour as its mark. The comparator retains the entry amount in the starting currency. A missing hour before the outcome is established makes the path unknown.

Live discount signals capture the wallet limit once. A new signal in an unconfigured market has zero available capital. Older signals and historical replays have unknown wallet budgets and display a price-only comparison. These hourly averages establish neither executable quantities nor actual fills, spread or gold costs.
