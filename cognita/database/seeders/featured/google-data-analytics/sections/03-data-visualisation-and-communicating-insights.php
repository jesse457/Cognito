<?php

declare(strict_types=1);

return [
    'title' => 'Data Visualisation and Communicating Insights',
    'description' => 'This section covers choosing the right chart, building a dashboard people can read at a glance, and presenting a finding so that the audience knows what to do next.',
    'lessons' => [
        [
            'title' => 'Choosing the Right Chart for the Question',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to pick a chart type that matches the comparison or relationship in your data, and avoid the choices that mislead.

The chart follows the question. Use a bar chart to compare categories, a line chart to show change over time, a scatter plot for the relationship between two quantitative variables, a histogram to show the distribution of one variable, and a box plot to compare distributions. Pie charts work only for a small number of parts of one whole.

A worked example: comparing monthly churn across six regions is a bar chart, plotting churn rate against average contract value is a scatter plot, and plotting churn rate by month for two regions is a line chart. A pie chart of the same six regions would force the reader to compare angles, which is far harder than comparing bar lengths.

Common mistakes include using a truncated axis on a bar chart, which exaggerates differences, and plotting twenty series on one line chart, which turns a chart into a tangle.

Practice by taking one finding you have reported recently and redrawing it with the chart type that fits the question.

Check yourself: which chart shows the distribution of order values in a month? The correct answer is a histogram, because it shows frequency by value bin.

Next, you will assemble several charts into a dashboard.
LESSON,
        ],
        [
            'title' => 'Building a Dashboard in Looker Studio or Tableau',
            'type' => 'video',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to build a dashboard with a clear question, a consistent layout, filters that work, and measures that refresh from the data source.

A dashboard answers one question for one audience. Start by writing the question at the top of the page, for example which regions are losing customers, then choose two or three visuals that each answer a part of it. Put the headline number at the top, the trend beneath it, and the breakdown last so the reader can stop at the depth they need.

In Looker Studio you connect a data source, add a chart, set the dimension and the measure, and then control the page with a filter control and a date range. In Tableau you work with a worksheet and a dashboard, and you set the same idea through marks cards and filters.

A worked example: a churn dashboard with a headline card showing overall churn of 3.8 percent, a line chart of churn by month, a bar chart by region, and a filter for product line. The three charts all use the same measure definition so the numbers agree, which is the single most important rule in dashboard design.

Common mistakes are mixing definitions of the same metric across charts, adding filters that only affect some visuals, and putting decorative charts that do not support the question.

Practice by building a three-chart dashboard for a metric you own and asking a colleague to state the takeaway in one sentence.

Check yourself: what should a reader be able to do in the first five seconds? The correct answer is to see the headline number and its trend.

Next, you will learn to narrate the finding for people who did not run the analysis.
LESSON,
        ],
        [
            'title' => 'Storytelling with Data and Presenting Findings',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to structure a data story, write an insight statement that carries a recommendation, and present to an audience with limited time.

A data story follows the structure of a good argument: the context, the tension, the resolution and the ask. The context says what the business does and why the question matters now. The tension states what the data shows and why it is a problem, with the number and the comparison. The resolution explains what the analysis found. The ask states the action you are recommending and what it is worth.

A worked example: context, revenue grew 12 percent while support tickets grew 40 percent. Tension, the drop in repeat purchases tracks the ticket growth in the second quarter. Resolution, customers who contacted support twice churned at three times the rate. Ask, fund a two-agent support shift this quarter to recover an estimated 180 thousand dollars in renewals.

Write insight statements with the number in them. Not engagement declined but average session length fell from 11 minutes to 6 minutes after the release, which tells the reader what happened and how much.

Common mistakes include presenting the method before the finding, and ending with a summary that contains no recommendation.

Practice by rewriting the last three slides of a report so that each states a finding with a number and the final slide makes a clear ask.

Check yourself: what is the difference between a finding and an insight? The correct answer is that a finding states what the data shows, while an insight explains what it means and what to do.

Next, you will put the whole workflow together in a case study.
LESSON,
        ],
        [
            'title' => 'Check Yourself: Visualisation and Communication',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to defend a chart choice and present a finding with clarity.

Check yourself, question one: which chart best shows change over time? The correct answer is a line chart.

Check yourself, question two: why should bar chart axes start at zero? The correct answer is that a truncated axis exaggerates the apparent size of the differences.

Check yourself, question three: how many visuals should a focused dashboard carry? The correct answer is a small number, usually two to four, each supporting the headline question.

Check yourself, question four: what must stay consistent across dashboard visuals? The correct answer is the definition of every measure.

Check yourself, question five: what makes an insight statement useful? The correct answer is that it contains the finding, the number and the implication.

Check yourself, question six: what should the final slide of a findings deck contain? The correct answer is a clear recommendation with the expected value.

Practice by reviewing your last dashboard and deleting every visual that does not support the headline question.

Next, you will run a full case study from question to recommendation.
LESSON,
        ],
    ],
];
