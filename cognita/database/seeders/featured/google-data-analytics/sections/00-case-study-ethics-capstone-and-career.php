<?php

declare(strict_types=1);

return [
    'title' => 'Case Study, Ethics, Capstone and Career',
    'description' => 'This final section puts the whole process into one case study, sets the ethical expectations for working with data, gives the portfolio capstone brief, and points to the next steps.',
    'lessons' => [
        [
            'title' => 'Structuring a Case Study End to End',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to run a complete analysis from business question to recommendation, and document it so another analyst can repeat it.

A case study has five movements. The ask defines the business question and the decision that depends on it. The prepare stage profiles the data, checks quality and documents every transformation. The process stage cleans, queries and analyses, keeping the steps reproducible. The analyse stage tests the hypothesis and analyses the results, including the cases that contradict the story. The communicate stage presents the recommendation with the evidence, the limitations and the expected value.

A worked example using a subscription dataset: the ask is to reduce involuntary churn in the first ninety days. Preparation finds 12 percent of records with a missing billing country, which are excluded and reported. Processing joins subscriptions to payment attempts on customer id. Analysis compares churn by plan and by payment failure count, finding that customers with two failed payments churn at four times the baseline rate, and the first month of tenure also doubles the risk. Communication recommends a dunning retry sequence in week one, worth an estimated 120 thousand dollars.

Common mistakes include analysing before agreeing what the decision is, skipping the contradicting cases, and leaving the transformation steps undocumented.

Practice by writing the five headings for a case study on an issue you know, then fill in the ask and the expected value only.

Check yourself: what makes an analysis reproducible? The correct answer is that another analyst can follow the same steps on the same data and get the same numbers.

Next, you will consider the obligations that come with handling real data.
LESSON,
        ],
        [
            'title' => 'Ethics, Privacy and Bias in Analysis',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to apply a practical ethics checklist to an analysis plan and recognise the most common ways bias enters a dataset.

An ethics checklist has four questions. Do we have permission and a lawful basis to use this data? Have we collected only what the task needs? Can individuals be identified in the output, and if so have we aggregated or masked them? Will the result be used in a way that harms the people in the data?

Bias enters in three common ways. Historical bias is present in the outcomes the data records. Measurement bias happens when a group is measured differently or less often. Representation bias happens when the sample under-represents the population the model will be used on.

A worked example: a credit model trained on five years of loan approvals reproduces the pattern of that period, including the regions that were historically underserved. Evaluating overall accuracy looks fine, but the error rate for one region is twice the rate for another, and the affected customers are the ones with the least recourse. The response is to measure error rates by group, document the limitation, and decide explicitly whether to deploy, adjust the threshold by group, or stop.

Common mistakes include treating the data as neutral because it exists in a database, and removing identifiers without noticing that a combination of dates and locations can still identify people.

Practice by writing a one-paragraph ethics note for an analysis plan, covering consent, minimisation, aggregation and intended use.

Check yourself: does removing names make a dataset anonymous? The correct answer is no, because quasi-identifiers such as postcode, date and age can still identify people.

Next, you will build a portfolio project that demonstrates the whole workflow.
LESSON,
        ],
        [
            'title' => 'Capstone Project Brief and Portfolio',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to plan, execute and present a portfolio project that proves you can do the work of an analyst.

The brief has seven deliverables. A one-page proposal names the decision maker, the question and the deadline. A data dictionary describes the source, the grain of each table and the meaning of every column. A reproducible notebook or script loads the data and applies the cleaning steps in order. An exploration section shows the distributions and the quality checks. An analysis section answers the question with the right technique, including a comparison against a simple baseline. A presentation gives the finding, the recommendation, the expected value and the limitations. A short reflection explains what you would do differently with more time or better data.

A worked example: a project on delivery delays for a food delivery service, using 180 thousand orders across four cities. The analysis finds that the median delay is 11 minutes in the city with the highest volume, driven by a single courier cluster, and a simple rebalancing of two zones removes 40 percent of the late orders, worth 62 thousand dollars a month in retention.

Common mistakes include starting the analysis before the proposal is agreed, skipping the baseline comparison, and presenting charts without a recommendation.

Practice by writing the one-page proposal for your own capstone today, including the decision maker and the value at stake.

Next, you will prepare for the assessments and for the job itself.
LESSON,
        ],
        [
            'title' => 'Check Yourself, Career Preparation and Further Study',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to plan your next steps and sit the certificate assessment with confidence.

Check yourself, question one: what is the first deliverable of a case study? The correct answer is the ask, which names the decision and the deadline.

Check yourself, question two: why compare against a baseline? The correct answer is that it shows whether the added complexity earns its place.

Check yourself, question three: what is measurement bias? The correct answer is that a group is measured differently or less often than others.

Check yourself, question four: what does a data dictionary contain? The correct answer is the source, the grain and the meaning of every column.

Check yourself, question five: what belongs in the limitations section? The correct answer is the assumptions, the data gaps and the threats to validity.

Check yourself, question six: what should every presentation close with? The correct answer is a recommendation with an expected value and a date.

Career preparation: build a portfolio of two projects, one analytical and one business-facing, write a short summary of each in the language of the role, practise presenting a finding in five minutes, and keep a record of the tools you used. For roles in business analysis, the core tools are spreadsheets, SQL and a dashboard tool; for analyst roles, add Python or R and one visualisation library. The certificate assessment follows the same structure as the case study you have just completed, so practise under time pressure with a real dataset.

Further study: the official certificate page is at https://www.coursera.org/professional-certificates/google-data-analytics, the course catalogue at https://www.coursera.org/learn/google-data-analytics, the Google career certificate overview at https://grow.google/certificates/data-analytics/, and Coursera Plus details at https://www.coursera.org/courseraplus. Keep the original certificate case study and your capstone portfolio as evidence of the work.

That closes the course: take the capstone from proposal to presentation, and keep both projects in your portfolio.
LESSON,
        ],
    ],
];
