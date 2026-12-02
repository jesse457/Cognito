<?php

declare(strict_types=1);

return [
    'title' => 'The Data Analytics Process: Questions, Data, Analysis and Communication',
    'description' => 'This section covers the ask list, SMART business questions, the six-phase analytics process in practice, and how to structure an analysis and communicate findings. Learners finish able to take a vague stakeholder request and turn it into an evidence-backed recommendation.',
    'lessons' => [
        [
            'title' => 'The Ask List and Turning Vague Requests into SMART Questions',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain what an ask list is, convert a vague stakeholder request into a SMART question, and write a question that names its metric, population, period and decision.

An ask list is the prioritised set of business questions an analyst intends to answer. In practice it is less a document than a negotiation: the stakeholder brings a need, the analyst translates it into something answerable with data, and both agree on priority and on what a useful answer looks like. The Ask Questions to Make Data-Driven Decisions course in the certificate programme makes this explicit, because a vague ask is the single largest source of wasted analysis.

SMART is the standard checklist for a well-formed question. Specific means the object of study is named. Measurable means there is a defined metric and a way to compute it. Achievable means the required data actually exists and can be accessed. Relevant means the question connects to a decision someone will actually make. Time-bound means there is a specific period, because most business behaviour drifts over time and a question without a window cannot be compared to anything.

The most important technique is attaching a decision to the question. A better question is not "What is our customer churn rate?" but "Should we fund a retention campaign aimed at monthly subscribers, judged by whether churn falls below five percent among accounts on monthly plans before the end of the quarter?" That formulation names the metric, the segment, the threshold, the deadline and the decision.

Worked example. A stakeholder asks, "Why are sales down?" That is not answerable as stated, because down relative to what, for which products, and since when? The analyst asks three clarifying questions and returns with: "For the West region, did the year-over-year revenue decline for business software in Q2 2025 stem from lost renewals or reduced new-logo sales?" Two candidate causes, one population, one period, one comparable baseline, and a decision attached to each cause.

Common mistakes include accepting the first framing of a question, asking about data the organisation does not hold, leaving the decision implicit, and using a metric whose definition nobody agrees on. Another is asking a question whose answer cannot change anything, which produces a report nobody reads.

Practice task. Write down three requests you have received at work or study. Rewrite each as a SMART question with a named decision, then list the data each would require and mark any field you are unsure exists.

Check yourself. Why does attaching a threshold to a question help, beyond making it sound precise? The correct answer is that a threshold creates a decision rule, so the analysis ends in an action rather than an observation; without it you can report a number and still leave the stakeholder stuck.

In the next lesson you will follow a single business question through all six phases of the analytics process.
LESSON,
        ],
        [
            'title' => 'Walking a Business Question Through the Six-Phase Analytics Process',
            'type' => 'video',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to run one business question through the ask, prepare, process, analyse, share and act phases, and explain what evidence each phase should produce.

The ask phase establishes the decision, the metric definition, the population and the deadline, and it produces a written agreement that prevents later disagreement about what was actually answered. The prepare phase identifies sources and decides what to collect, noting format, volume, ownership and access. It also surfaces ethical and privacy constraints, because personal data requires a lawful purpose and the collection should be proportional to the question.

The process phase is where data becomes analysable: duplicates removed, missing values handled, types corrected, units standardised, outliers investigated rather than blindly deleted. The analyse phase is where you compute, compare, segment and test. The share phase communicates the finding, and the act phase implements and measures.

Worked example. A food delivery business asks whether to expand into a new city. In ask, the team agrees the decision is whether to sign a lease next quarter and the metric is monthly contribution margin per delivery area, with a threshold of positive contribution by month six. In prepare they gather order-level data, driver supply data, competitor pricing and a survey. In process they discover that roughly eleven percent of delivery timestamps are recorded in UTC while the rest are local, which suppresses apparent evening demand, so they standardise everything to one timezone.

In analyse they find demand is concentrated in two weekday dinner windows but only on weekends the average delivery fee falls below the promotional offer. In share they recommend a weekend-only launch with a revised fee, and show the margin sensitivity table. In act they run a twelve-week pilot and measure against the same thresholds.

Common mistakes include spending too long in prepare because the data feels more comfortable than the question, treating the process phase as optional because "the data looks fine", and closing the project after share without ever checking whether the recommendation changed the metric. Analysts also make the mistake of letting an attractive finding pull the analysis away from the agreed question.

Practice task. Take the SMART question you wrote in the previous lesson and produce one sentence for each of the six phases, naming the artefact each phase produces, such as a written scope, a source inventory, a cleaning log, a query file, a one-page summary and a measurement plan.

Check yourself. During which phase should the analyst define the threshold that will be used to evaluate success? The correct answer is the ask phase, because defining success later lets the analyst quietly pick whichever outcome looks best.

Next you will learn to structure the analysis itself and to communicate a finding so that it survives contact with a sceptical stakeholder.
LESSON,
        ],
        [
            'title' => 'Structuring the Analysis and Communicating the Finding',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to break a question into components before analysing, choose metrics that carry decision-relevant information, and present a finding with context, evidence and a recommendation.

A well-structured analysis decomposes the question into pieces that can be answered individually. For a revenue question the components are usually volume and price, split by segment, split by time, and separated into new business versus existing business. This decomposition turns one vague number into a set of specific ones, and it reveals where the data is missing. A useful discipline is to write the decomposition as a small table of metric, segment and period before running a single query, because that table doubles as a checklist when the results come back.

Metric selection matters more than technique. A count is rarely more informative than a rate: two hundred complaints sounds alarming until you learn there were twenty thousand orders. Comparisons need a baseline, and the baseline should be sensible, such as the same period last year rather than last month when seasonality is strong. Avoid metrics that can be gamed by their own reporting, and always show the denominator next to the numerator.

Communication is a separate skill from analysis. A finding without context is noise. The Share Data Through the Art of Visualization course stresses that a good presentation answers the audience's question, leads with the conclusion, and uses a visual only when the visual makes the comparison faster than words. Put the finding in the title, support it with one clear exhibit, state the caveat, and end with the recommendation and the owner.

Worked example. A declining subscription figure is investigated by decomposing into starts, cancellations and reactivations. Cancelled accounts are concentrated in one plan tier that changed price in March, but that tier also has the highest reactivation rate, so simply removing the price change would overstate the impact. The summary presented to leadership reads: "The 4.1 percent revenue decline is concentrated in the Team tier, where a March price increase coincided with a 9 percent drop in new subscriptions; reactivation partially offsets the loss, so the net revenue effect is 1.8 percent. Recommend a targeted introductory price for Team tier instead of reverting the increase."

Common mistakes include presenting the method instead of the conclusion, drowning the audience in exhibits, quoting percentages without denominators, hiding inconvenient segments, and offering a diagnosis without a recommendation that names an owner and a date.

Practice task. Take a finding from your own life or work and write it in three sentences: first the finding with a number and a comparison, second the caveat, third the recommendation with an owner. Then check that each sentence would survive being read aloud to a sceptical executive.

Check yourself. Why must a baseline be chosen before seeing the results? The correct answer is that choosing afterwards invites you to select whichever comparison flatters the result, and a number without a meaningful baseline has no interpretation.

In the next lesson you will build the data literacy needed to choose the right measures in the first place, covering data types, measurement and data quality.
LESSON,
        ],
        [
            'title' => 'Process Check: Questions, Phases and Communication',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight questions about the analytics process, justify each answer, and repair a weak analysis plan before it wastes a colleague's week.

Question one. What are the six phases of the analytics process in order? Answer: ask, prepare, process, analyse, share, act.
Question two. What does the ask phase produce? Answer: an agreed question with a defined metric, population, period, threshold and attached decision.

Question three. Why is "Why are sales down?" not a usable question? Answer: it has no population, no period, no baseline and no specified decision, so any answer would be a guess about what was being asked.
Question four. A stakeholder wants a count of support tickets. Why might the count mislead? Answer: without the denominator of total orders or accounts, the number cannot be interpreted as a rate or trend, and a rising count may simply reflect growth in volume.

Question five. During which phase is the threshold for success agreed? Answer: the ask phase, before results exist, so it cannot be reverse engineered to favour a preferred outcome.
Question six. What is the point of a decomposition table before running queries? Answer: it makes the components of the question explicit, reveals where data is missing and serves as a completeness checklist for the results.

Question seven. Why should a timezone inconsistency be fixed in the process phase rather than ignored? Answer: it corrupts the metric itself, so every downstream comparison and chart inherits the error; fixing it later means redoing the analysis.
Question eight. What three things does a one-page finding contain? Answer: the finding with numbers and a baseline, the caveat or limitation, and a recommendation naming an owner and a date.

Common mistakes in self-assessment are choosing a phase you recognise rather than the phase the question belongs to, and accepting an answer about process without being able to give a concrete example of it.

Practice task. Write a full analysis plan for a question of your own using the six phases, then give it to a colleague and ask them to find one place where your plan would allow two analysts to disagree about what "done" means. Repair that place.

Check yourself. If two analysts could interpret your plan differently, what is the single most likely missing element? The correct answer is an explicit metric definition including population, period, unit and denominator, because ambiguous metrics are the usual root cause of irreconcilable results.

Next you will move from process to data literacy, so that every metric you define rests on an understanding of data types and measurement.
LESSON,
        ],
    ],
];
