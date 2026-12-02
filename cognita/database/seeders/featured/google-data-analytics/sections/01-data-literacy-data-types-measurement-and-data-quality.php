<?php

declare(strict_types=1);

return [
    'title' => 'Data Literacy: Data Types, Measurement and Data Quality',
    'description' => 'This section covers the four measurement scales, structured and unstructured data, the components of a data table, and the dimensions of data quality that analysts must verify before trusting a result.',
    'lessons' => [
        [
            'title' => 'Data Types, Measurement Scales and the Anatomy of a Data Table',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to classify a variable as nominal, ordinal, discrete or continuous, distinguish structured from unstructured data, and label the field, row, cell and record components of a dataset.

Measurement scales determine which analytical operations are legitimate. A nominal variable names a category with no inherent order, such as payment method or country; you can count it and split it, but you cannot average it. An ordinal variable has a meaningful order without equal spacing, such as a satisfaction rating from one to five; median and percentage-point comparisons work, arithmetic means do not carry much meaning. A discrete variable is a count, such as number of calls per day, and takes whole values. A continuous variable is measured on a scale and can take any value within a range, such as revenue, weight or duration. Asking which scale you are on prevents a whole class of silent errors, including reporting the average of a star rating as if it were a physical quantity.

The second axis is structure. Structured data has a fixed schema, typically rows and columns with a defined type per column. Semi-structured data, such as nested JSON or XML, has no fixed schema but is still machine-readable. Unstructured data, such as free-text reviews, images or audio, has no predefined model and usually needs some form of extraction or labelling before it can be tabulated. The Prepare Data for Exploration course in the certificate programme makes the point that analysts choose sources knowing which of these they are dealing with, because the analysis method differs completely between a column of numbers and a folder of customer call transcripts.

A data table has four components. A field is a column, named by a header. A row is a record. A cell is one value at the intersection of a row and a field. The data point is the value itself. In wide format, each subject occupies one row and each variable occupies a column. In long format, each observation of a variable occupies its own row with a key and a value, which is the structure that most analytical tools, including SQL aggregation and pivot tables, handle most naturally.

Worked example. A retail table has fields order_id, order_date, customer_id, product, units, unit_price and region. order_id and customer_id are identifiers, which are nominal and carry no arithmetic. order_date is a temporal field that behaves like continuous at best and is usually bucketed into months or quarters for analysis. units is discrete, unit_price is continuous, product and region are nominal. If the analyst asks for the average product rating across the table, they have mixed a nominal field into a numeric operation and must instead report the percentage distribution by rating value.

Common mistakes include averaging ordinal ratings, treating an identifier as a number and dividing by it, assuming a date is a number, and reshaping data by hand instead of using the pivot or unpivot tools that keep the transformation reproducible.

Practice task. Build a table of ten variables from a dataset you know, with columns for variable, data type, measurement scale, business meaning and an example value. Then mark any variable whose scale makes averaging invalid.

Check yourself. Why is a customer_id treated as nominal rather than numeric? The correct answer is that the digits are labels with no magnitude meaning, so a customer with a higher id is not larger, older or worth more, and arithmetic on identifiers produces meaningless results.

Next you will follow a single field through its lifecycle, from collection to reuse, and see where measurement quality breaks down.
LESSON,
        ],
        [
            'title' => 'The Data Lifecycle of a Field and Where Measurement Breaks',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to trace a field through the stages of data collection and use, identify where bias and drift enter a metric, and judge whether a dataset is credible before you build on it.

A field does not simply appear. It is designed, collected, transmitted, stored, transformed, interpreted and eventually retired. At each hand-off something can be lost or altered. A sensor drifts. A form field is renamed. A merge duplicates rows. A currency is stored without its unit. A team reinterprets what "active customer" means without telling anyone. This is why the certificate programme treats the data life cycle as a chain of custody rather than a single event, and why the Process Data from Dirty to Clean course spends an entire module on integrity before cleaning.

Credibility has four practical tests. Provenance asks where the data came from and who owns the collection process. Completeness asks whether all expected records and periods are present. Consistency asks whether the same concept is measured the same way across sources and time. Transparency asks whether the definitions, transformations and exclusions are documented well enough for someone else to reproduce the result. A dataset that fails provenance cannot be defended no matter how clean it looks.

Bias enters mostly through collection. Selection bias arises when the sampled population differs from the target population. Survivorship bias arises when only records that still exist are observed. Measurement bias arises when the instrument systematically over- or under-states a value, such as a survey question phrased to encourage agreement. Non-response bias arises when people who decline differ systematically from people who respond. Unbiased collection is not a claim that data is perfect; it is a claim that known sources of distortion have been identified and either corrected or disclosed.

Worked example. A company measures weekly active users from app events. The team notices a jump of eighteen percent in March and celebrates a successful campaign. On inspection, the March release changed how session timeouts were logged, so a single user generating three background events now counts as three sessions. The metric was not biased by intent; it was biased by an undocumented change in the collection process. The fix is to fix the definition, restate history, and add a changelog entry so the same drift cannot silently recur.

Common mistakes include accepting a number because the source is a system of record, ignoring that a metric definition changed mid-series, failing to ask who is missing from the data, and treating a spike in a dashboard as a real-world change without checking for pipeline changes.

Practice task. Choose one metric your organisation or school reports regularly. Trace its collection path in three sentences, name the most likely point of distortion, and write the question you would ask the owner about definition changes.

Check yourself. Why is a documented definition change more dangerous than a known error? The correct answer is that a known error has a known magnitude and can be corrected, whereas a definition change silently restates history, so every comparison made before and after it becomes invalid.

Next you will examine data quality as a set of measurable dimensions you can test mechanically.
LESSON,
        ],
        [
            'title' => 'Data Quality: Accuracy, Completeness, Consistency, Timeliness and Validity',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to define five dimensions of data quality, design a test for each, and explain why quality must be assessed before analysis rather than after a surprising result.

Accuracy is whether a value matches the real-world truth. You rarely test it directly; you test it by reconciliation against an independent source, such as matching row counts and totals between a billing export and the general ledger, or spot-checking a sample of records against source documents. Completeness is whether everything expected is present, measured as row counts against a source system's totals, missing-value rates per column, and gaps in date sequences. A daily file that simply stops on a Sunday may be silently missing a day of trading.

Consistency is whether the same thing is represented the same way everywhere. It fails when one team writes "1,250" and another writes "1250.00", when dates mix formats, when a categorical field has six spellings of one value, or when a metric means different things in two dashboards. Timeliness is whether the data is available and fresh enough for the decision. A dataset delivered every Monday for a decision needed every Friday fails on timeliness even if it is perfectly accurate.

Validity is whether each value satisfies the rules its field implies: order_date earlier than ship_date, discount between zero and one, quantity a positive integer, email addresses matching a basic pattern. These are often encoded as constraints in a database, which is why the certificate programme spends time on databases in Prepare Data for Exploration.

Worked example. A marketing team wants to analyse campaign returns. A quick profile finds 4.2 percent of rows have a null campaign_id, two percent have a revenue value of negative one used as a placeholder for refunds, and the same order appears three times because the export appended updates rather than replacing them. These are different problems with different fixes: null identifiers need a join or exclusion decision, negative one must be converted to a typed refund value, and duplicated rows need de-duplication against a stable key. Accuracy cannot even be assessed until these structural issues are resolved.

Common mistakes include treating quality as a single score rather than a set of dimensions, testing only the columns you plan to use, cleaning silently without logging what changed, and running the analysis first so that quality problems look like interesting findings.

Practice task. Choose one dataset and write one test for each of the five dimensions, in the specific terms of that dataset. For example, for timeliness: maximum event timestamp minus extraction timestamp must be under one hour.

Check yourself. Why does a duplicated order row affect accuracy even though every individual value in it is correct? The correct answer is that accuracy applies to the record as a whole: when one order is represented three times, the totals derived from it are wrong even though no cell contains a false value.

Next you will put this literacy to work in the first hands-on tool of the programme, Google Sheets.
LESSON,
        ],
        [
            'title' => 'Data Literacy Check: Types, Lifecycle and Quality',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight data literacy questions with confidence, explain the reasoning behind each answer, and diagnose a small dataset for quality problems before attempting analysis.

Question one. Which scale allows meaningful medians but not meaningful means? Answer: ordinal, because the order is real but the spacing between levels is not, so averaging treats unequal gaps as equal.
Question two. Is a postal code nominal or ordinal? Answer: nominal. It identifies an area and the digits encode a route hierarchy, not a magnitude, so it must not be averaged or subtracted as a number.

Question three. What is the difference between wide and long format? Answer: wide gives each subject one row and each variable its own column, while long gives each observation of a variable its own row with a key and a value; long format is the structure most aggregation tools expect.
Question four. Name the four elements of a data table. Answer: field, row, cell and data point, where the field is a column identified by its header.

Question five. What is selection bias? Answer: it arises when the people or records included in the data differ systematically from the population the analysis is meant to describe.
Question six. Why is survival bias common in subscription data? Answer: because cancelled accounts often disappear from the extract, leaving only active subscribers and therefore only the people who did not churn.

Question seven. Give one concrete test for completeness. Answer: compare the row count and date range in the extract against the source system's own totals for the same window, and check for missing days in the sequence.
Question eight. Why is a data cleaning log valuable? Answer: it makes every change reviewable and reproducible, and it tells the consumer of the data what was altered and what was deliberately left alone.

Common mistakes in self-assessment are choosing a technically accurate but vague answer over a concrete one, and skipping the worked reasoning. If you cannot name the specific test you would run, you do not yet know how to check that dimension.

Practice task. Take a small dataset of at least twenty rows, write a one-paragraph profile covering the five quality dimensions, and list three specific values or patterns you would check first. Compare your checks with a colleague's profile.

Check yourself. A dataset has every value within valid ranges and no missing fields, yet the results are wrong. Which quality dimension is most likely failing? The correct answer is consistency, because the fields are individually well formed but may represent different definitions, units or time periods from one another.

Next you will begin working with data in Google Sheets, learning how references, formulas and pivot tables turn a flat table into an answer.
LESSON,
        ],
    ],
];
