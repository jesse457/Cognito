<?php

declare(strict_types=1);

return [
    'title' => 'Orientation: What Data Analytics Is and How This Certificate Works',
    'description' => 'This section defines data analytics, maps the data life cycle and the analytics process, and explains how the Google Data Analytics Professional Certificate on Coursera is structured, what tools it teaches and what it costs.',
    'lessons' => [
        [
            'title' => 'What Data Analytics Is and Why Organizations Hire Analysts',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to define data analytics in your own words, distinguish analysis from analytics, and name the kinds of value an analyst creates for a business.

Data are facts in many forms: numbers, text, timestamps, locations, images. Data analytics is the collection, transformation and organisation of those facts so that you can draw conclusions, make predictions and drive informed decisions. That definition comes from the certificate programme's own published FAQ, and it rules out a common misconception: analytics is not the act of making charts. A chart is an output; analytics is the reasoning chain behind a defensible recommendation.

Three kinds of value sit at the end of that chain. Descriptive value answers what happened: revenue fell eight percent in the third quarter, concentrated in two regions. Diagnostic value asks why it happened: refunds rose because a faulty component reached the assembly line in June. Predictive value asks what is likely next, and prescriptive value asks what to do about it. Most entry-level analyst work lives in description and diagnosis, where clean data and sound arithmetic matter more than modelling.

Worked example. A regional manager at a bicycle retailer asks whether to expand into three new cities. A weak analyst immediately starts counting website traffic. A strong analyst first establishes what must be true for expansion to pay off, what data would reveal that, and whether the data is trustworthy. The analysis ends by recommending a pilot in one city, because demand is strong in two of the three but unsupported in the third.

Common mistakes at this stage include answering the question you were handed instead of the question behind it, presenting insights without a recommendation, and treating a first-pass descriptive statistic as an explanation. Another is mistaking precision for accuracy: a decimal place does not make the underlying data more reliable.

Practice task. Write down one business decision you could influence in your own life, work or study. List the data that would need to exist, the metric you would lead with, and the recommendation you might ultimately give. Keep it to one page.

Check yourself. A stakeholder asks for a dashboard showing monthly sales. What is missing from that request that you must supply before starting work? The correct answer is the decision the dashboard supports. Without it you cannot know which metrics matter, what window to chart, how much detail is useful, or what action to take when a number moves.

In the next lesson you will map the data life cycle and the analytics process, so that this kind of question lands in a known sequence rather than an improvised one.
LESSON,
        ],
        [
            'title' => 'The Data Ecosystem, the Data Life Cycle and the Analytics Process',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe the data life cycle and the analytics process as two distinct frameworks, place your own work in both, and explain why analysts iterate between asking and analysing.

The data life cycle describes where data exists across an organisation: planning, collection, processing, storage, analysis, dissemination and disposal. The analytics process describes what an analyst does about one specific question. The certificate programme teaches these as the data life cycle and the data analysis process, and the distinction matters because the first is mostly owned by data teams and the second is owned by you.

The analytics process has six phases: ask, prepare, process, analyse, share and act. Ask defines the business question and the decision behind it. Prepare decides what data to collect, where it comes from and what its limitations are. Process cleans and structures it. Analyse applies logic, calculations and tools. Share communicates findings. Act implements the recommendation and measures the result, which closes the loop and starts the next question.

The most common misunderstanding is that the process is a straight line. It is not. Good analysts loop: an analysis suggests a new question, the new question needs a different cut of the data, and that request can send you back to preparation. The data life cycle is continuous too, because a delivered dashboard becomes a new data source for the next decision.

Worked example. A subscription company wants to know why churn rose from 4.1 percent to 5.8 percent in March. In ask, the team agrees the metric is logo churn among monthly subscribers. In prepare they locate churn in the billing system and plan events in the product stream. In process they discover March contains a duplicated billing run, creating fake cancellation records; fixing that drops observed churn to 4.4 percent, close to baseline.

Common mistakes include treating cleaning as a one-time chore before analysis, skipping the act phase so nobody checks whether the recommendation worked, and running the analysis before agreeing what the decision is.

Practice task. Take a real problem you can observe, such as studying habits or a club's attendance, and map it onto all six phases in one sentence per phase. Mark the phase where you currently are.

Check yourself. Why does an analyst recommend measuring the outcome after acting rather than stopping at the recommendation? The correct answer is that a recommendation is a hypothesis about cause and effect, and only follow-up measurement separates a useful intervention from a lucky one.

Next you will look at how the Google Data Analytics Professional Certificate is structured on Coursera, what it teaches and what it costs.
LESSON,
        ],
        [
            'title' => 'How the Google Data Analytics Certificate Is Structured and What It Costs',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to name the courses in the Google Data Analytics Professional Certificate, list the tools the programme teaches, and state the published Coursera price and how the credential is earned.

The certificate is a career credential offered on Coursera by Google Career Certificates with no degree or prior experience required. The published programme page lists it as a nine-course series with more than 180 hours of instruction and hundreds of practice-based assessments. The sequence runs Foundations: Data, Data, Everywhere, then Ask Questions to Make Data-Driven Decisions, Prepare Data for Exploration, Process Data from Dirty to Clean, Analyze Data to Answer Questions, Share Data Through the Art of Visualization, Introduction to Data Analysis Using Python, Google Data Analytics Capstone: Complete a Case Study, and a final career-focused course on accelerating your job search with AI.

The published tool list is spreadsheets, SQL, Python, Tableau and presentation software, with Google Sheets or Microsoft Excel chosen by the learner for spreadsheet work. BigQuery appears in Prepare Data for Exploration as the cloud warehouse where learners run SQL against large public datasets. One currency point matters: earlier versions taught R and the Grow with Google page still lists R for some regional variants, but the current Coursera FAQ states that this programme teaches Python and does not cover R in the curriculum, while encouraging learners to explore R afterwards.

On price, the Coursera programme page states that in the U.S. and Canada Coursera charges $49 per month after an initial 7-day free trial, and that most learners complete the certificate for under $300 at under ten hours a week over six months. Coursera Plus is also advertised, and a promotional banner at the time of writing showed $239 per year. Subscribing to one course in the certificate automatically subscribes you to the whole certificate, and you earn the credential by completing the work rather than by passing a proctored exam.

Worked example. A learner budgets six months at nine hours a week. At $49 per month that is $294 for the full series, close to the published estimate of under $300. If that learner also wanted the wider Coursera Plus library for unrelated courses, the $239 annual promotional rate would be cheaper than six months of certificate subscription alone, but it is a time-limited offer and should be checked at purchase.

Common mistakes include assuming the certificate requires a final exam, treating the monthly price as a one-time fee for the whole series, and buying only one course when the portfolio value lies in the series.

Practice task. Draft a realistic twelve-week study plan for the first four courses, allocating hours per week and naming one concrete artefact to produce in each course.

Check yourself. How is the certificate earned? The correct answer is by enrolling in the certificate and completing the coursework and assessments in the series; there is no separate proctored certification exam.

In the next lesson you will begin the analytical core of the programme with the process and the ask list.
LESSON,
        ],
        [
            'title' => 'Orientation Check: Concepts, Roles and Tools',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to score yourself against ten orientation questions, explain each answer in one sentence, and identify which topics to revisit before starting the analytics process material.

Question one. What is data analytics, according to the certificate programme's own published definition? Answer: the collection, transformation and organisation of data in order to draw conclusions, make predictions and drive informed decision making.
Question two. Name the six phases of the data analysis process in order. Answer: ask, prepare, process, analyse, share, act.

Question three. What is the difference between the data life cycle and the data analysis process? Answer: the life cycle describes where data sits across an organisation, from planning and collection through storage and disposal, while the analysis process describes the steps an analyst takes to answer one specific question.
Question four. Which of these belong to the published tool list: R, Python, SQL, Tableau, spreadsheets? Answer: spreadsheets, SQL, Python and Tableau; the current Coursera FAQ states R is not covered in the curriculum even though older versions taught it.

Question five. What is the published price for the certificate in the U.S. and Canada? Answer: $49 per month after the initial 7-day free trial, with most learners finishing for under $300 in total; Coursera Plus was also advertised with a $239 per year promotional rate at the time of writing.
Question six. Does the certificate require a separate proctored exam? Answer: no, the credential is earned by completing the coursework and assessments in the series.

Question seven. Why must the ask phase come before the prepare phase? Answer: the question determines which data you need, which you cannot collect sensibly without knowing what the answer must support.
Question eight. A colleague says a pie chart of regional revenue is the analysis. What is missing? Answer: the reasoning chain from question through evidence to recommendation; the chart only communicates a finding.

Question nine. What does the act phase add? Answer: it closes the loop by measuring whether the implemented recommendation actually changed the outcome, which validates or refutes the causal reasoning behind the analysis.
Question ten. Which tool would you reach for to query a fifty-million-row table, and why not a spreadsheet? Answer: SQL in BigQuery, because a spreadsheet cannot hold or process that volume efficiently, while a warehouse query returns only the aggregated rows you need.

Common mistakes in self-assessment are guessing from vague familiarity, and reading the correct answer without being able to restate it in your own words. If you cannot paraphrase an answer, you have not learned it yet.

Practice task. Score yourself out of ten, then write a two-sentence explanation for every answer you got wrong and revisit that part of the section.

Check yourself. Which question from this list would you most likely be asked in a junior analyst interview, and can you answer it without looking? The correct answer is almost always the one about the six phases, because interviewers use it to see whether you have an analytical mental model rather than a list of tool names.

Next you will work through the analytics process itself, starting with the ask list and SMART questions.
LESSON,
        ],
    ],
];
