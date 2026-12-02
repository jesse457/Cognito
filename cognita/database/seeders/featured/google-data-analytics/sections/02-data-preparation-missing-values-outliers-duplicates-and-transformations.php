<?php

declare(strict_types=1);

return [
    'title' => 'Data Preparation: Missing Values, Outliers, Duplicates and Transformations',
    'description' => 'This section covers the core data cleaning work: detecting and handling missing values, investigating outliers, removing duplicates, applying transformations and documenting the cleaning with a defensible log.',
    'lessons' => [
        [
            'title' => 'Missing Values: Detection and the Difference Between Imputation and Exclusion',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to detect missing values in spreadsheets and SQL, classify why they are missing, and choose between exclusion, imputation and explicit labelling for each case.

Missing data is not one condition but several. A value can be missing at random, meaning its absence is unrelated to anything else; missing at random, meaning the absence is explained by other observed variables such as region or order size; or missing not at random, meaning the absence itself is informative, for example high-value customers are more likely to withhold a satisfaction score. The mechanism determines the correct treatment, and guessing at it is how analysts manufacture conclusions.

Detection starts with counting. In SQL, COUNT(column) ignores nulls while COUNT(*) counts rows, so comparing them reveals how many rows lack a value, and a query such as SELECT COUNT(*) - COUNT(discount) AS missing_discounts FROM sales gives the number directly. In Google Sheets, COUNTA counts populated cells, so =COUNTA(A2:A250) compared against the row count shows incompleteness, and conditional formatting on ISBLANK highlights the cells visually.

Exclusion means removing rows with missing values from the analysis. It is honest and simple, but it reduces your sample and can bias results if the missingness is systematic. Imputation means replacing the missing value with an estimate, such as the mean or median of the observed values, a group median, or a modelled prediction. Imputation keeps row counts intact but artificially compresses variability and can dilute genuine relationships. Explicit labelling, such as setting the value to "Unknown" and treating it as its own category, preserves the information that the value was absent and is often the most honest option for categorical fields.

Worked example. A sales table has 5,000 orders, and the discount field is null for 240 of them. Inspection shows all 240 nulls are from one sales region where discounts were never captured, which means the missingness is systematic rather than random. Excluding those rows would remove an entire region and bias any regional comparison, so the analyst instead labels them as "no_discount_recorded" in a separate flag column and keeps the rows for revenue analysis while excluding them only from discount analysis. A separate check finds the discount values that are present average 12 percent with a standard deviation of 6 percent, so a mean imputation would understate the true spread and is rejected.

Common mistakes include imputing before understanding the missingness mechanism, using the mean for skewed data when the median is more robust, dropping rows without recording how many were dropped, and treating a blank string or a zero as equivalent to a true missing value.

Practice task. Choose one field in a dataset you know. Count the missing values, compute the missing rate, and check whether missingness concentrates in one segment. Then write down the treatment you would use and the assumption behind it.

Check yourself. Why is mean imputation risky for a heavily skewed field such as transaction value? The correct answer is that the mean is pulled toward a few very large values, so replacing missing entries with it understates the typical case and reduces the variance of the field, making later tests look more conclusive than the data supports.

Next you will investigate outliers, which are often real information rather than errors.
LESSON,
        ],
        [
            'title' => 'Outliers, Duplicates and Type Conversions',
            'type' => 'video',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to distinguish an error outlier from a legitimate extreme value, detect and remove duplicate records safely, and convert mixed-type fields into consistent numeric and date formats.

An outlier is a value far enough from the rest of the distribution to warrant investigation. Statistical methods flag candidates rather than prove errors: the interquartile range rule flags values outside 1.5 times the interquartile range, and a z-score beyond about three standard deviations flags extreme observations. The critical step is interpretation. A transaction of 120,000 dollars is a candidate outlier; it might be a data entry error, but it might also be a genuine enterprise order that is the most valuable sale in the dataset. Deleting it because it is extreme biases the mean and hides a real market segment, and this is one of the most common errors in junior analysis. The correct response is to check the source, then decide whether to keep it, correct it, or analyse with and without it and report the sensitivity.

Duplicates come in two forms. Exact duplicates are identical records, usually caused by an extract running twice or an import appending rather than replacing. Near duplicates are distinct records that describe the same real-world event, for example the same customer and same order amount recorded on two dates. Exact duplicates are found with a grouping such as GROUP BY order_id HAVING COUNT(*) > 1, and near duplicates need domain rules, since no purely statistical test knows that two similar rows describe one order.

Type conversion issues are everywhere. Values imported from a system often arrive as text, so 1,234.50 becomes a string and SUM ignores it or fails. Dates appear in several formats and must be parsed to a single standard before comparisons work. Whitespace and inconsistent casing in categorical fields create fake categories such as "West", "west" and "West ".

Worked example. In a revenue field, the interquartile range rule flags eleven values above the upper fence, and inspection shows nine of them are legitimate bulk orders confirmed against invoices, while two are transcription errors of 54,900.00 that should read 549.00. The analyst corrects only the two confirmed errors, keeps the nine real orders, and reports that the median is unchanged while the mean falls from 4,210 to 1,884. Separately, 143 exact duplicate rows are found on order_id and removed, which reduces reported revenue from 2,914,770 to 2,899,140, a difference that must be disclosed because it changes every downstream total.

Common mistakes include deleting outliers without checking the source, treating all duplicates as errors when they are legitimate repeat events, cleaning in place without keeping a copy, and leaving text-formatted numbers in place after noticing that sums are wrong.

Practice task. In a dataset, find the interquartile range outliers for one numeric field, classify each as error or legitimate, and locate duplicates on a business key. Write a short list of the changes you made and the effect on the total.

Check yourself. Removing an extreme value changes the mean but leaves the median almost unchanged. What does that tell you about the data? The correct answer is that the distribution is skewed by that value, so the median is the more representative summary for typical cases and the mean is being dragged by the tail.

Next you will apply transformations and document everything you changed so the work can be reviewed and reproduced.
LESSON,
        ],
        [
            'title' => 'Transformations, Validation and Writing a Cleaning Log',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to apply standard transformations such as normalisation, standardisation, binning and date parsing, validate that the cleaned data still reconciles, and record every change in a cleaning log that a colleague can audit.

Transformation means reshaping values so they can be compared, aggregated or modelled correctly. Renaming or reformatting labels and standardising date and number formats are hygiene rather than analysis. Beyond that, standardisation centres a numeric field by subtracting its mean and dividing by its standard deviation, which puts fields with different units on a comparable scale for correlation and clustering. Normalisation scales a field to a bounded range such as zero to one, which is useful when a ratio between two fields would otherwise dominate. Log transformation compresses a right-skewed distribution so that extreme values stop dominating averages, and it is often the right first move for money-like variables. Binning converts continuous values into ordered categories, for example turning transaction values into low, medium and high bands, which simplifies reporting but discards detail, so it is a reporting choice more than an analytical one.

Validation is the proof that cleaning did not break the data. Reconcile row counts before and after, reconcile sums of key measures against the source system, confirm that no values fall outside their expected domain, and check that the number of distinct entities has not changed unexpectedly. A cleaning step that removes rows must show exactly which rows and why.

A cleaning log records the issue, the decision, the action and the effect. A useful log has columns for the field, the problem found, how many rows were affected, the rule applied, the before and after values, and a flag for whether the change is reversible. In SQL this is often a changelog table written with an INSERT that records old and new values; in a spreadsheet it is a second tab beside the data.

Worked example. A field called order_total arrives as text with currency symbols and thousands separators. The transformation plan is: strip non-numeric characters, convert to a number, verify that the row count is unchanged at 12,480, reconcile the new sum of 8,942,310.55 against the source ledger total, and flag 37 rows whose converted value differs from the source by more than one cent, which turns out to be a rounding rule in the source system. All of this is recorded in the log, and the original text column is retained so the change is reversible and auditable.

Common mistakes overwriting the original column so the change cannot be undone, standardising with parameters computed on the full dataset when they should come from the training set, transforming before validating, and describing cleaning steps verbally in a report instead of in a log that travels with the data.

Practice task. Build a cleaning log template with columns for field, issue, rule applied, rows affected, before value, after value and reversible. Apply it to one field in a dataset and reconcile the totals before and after.

Check yourself. Why should the original column be retained when you create a cleaned version? The correct answer is that it makes the transformation reversible and auditable, so a reviewer can verify the rule was applied correctly and the original evidence is not destroyed.

Next you will build the statistical grounding that lets you describe a dataset honestly and judge whether a sample supports a conclusion.
LESSON,
        ],
        [
            'title' => 'Data Preparation Check: Missing Values, Outliers, Duplicates and Logs',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight data preparation questions, justify each with the SQL or Sheets function involved, and write a defensible cleaning log for a small dataset.

Question one. How do you count rows with a missing discount in SQL? Answer: SELECT COUNT(*) - COUNT(discount) FROM sales, because COUNT(column) skips nulls while COUNT(*) counts all rows.

Question two. What are the three broad mechanisms of missingness? Answer: missing at random, missing at random given other observed variables, and missing not at random, in which the absence itself carries information.

Question three. When is labelling with an "Unknown" category preferable to imputation? Answer: when the field is categorical or when the missingness is systematic and meaningful, because labelling preserves the fact that the value was absent instead of inventing one.

Question four. Why must an outlier be investigated rather than automatically removed? Answer: because an extreme value may be a legitimate observation, and deleting real data biases the mean and hides a genuine segment of the population.

Question five. How do you find exact duplicate order records? Answer: group by the business key and filter groups with more than one row, for example SELECT order_id, COUNT(*) FROM sales GROUP BY order_id HAVING COUNT(*) > 1.

Question six. Why does a total change after deduplication, and why must you report it? Answer: because the duplicates were inflating every aggregate, so the corrected total is the truthful one and the size of the correction tells stakeholders how much the source data could not be trusted.

Question seven. What does standardisation do and when is it applied? Answer: it subtracts the mean and divides by the standard deviation to place a variable on a common scale, and it is computed from the training data when the data will feed a model.

Question eight. What four things should a cleaning log capture? Answer: the field and problem, the rule applied, how many rows were affected, and the before and after effect including whether the change is reversible.

Common mistakes in self-assessment are choosing a treatment without naming the assumption it rests on, and describing a cleaning action without quantifying its effect.

Practice task. Take a messy dataset, write a cleaning log with at least four rows, apply the logged changes, and reconcile row counts and key totals before and after. Have a colleague review the log alone and see whether they could reproduce your changes.

Check yourself. Which validation check would catch a cleaning step that accidentally deleted two hundred legitimate orders? The correct answer is reconciling the row count and key totals against the source system, because an unexpected drop of two hundred rows is visible there even when every individual remaining row is valid.

Next you will turn the prepared dataset into rigorous descriptive statistics and learn what a sample can and cannot support.
LESSON,
        ],
    ],
];
