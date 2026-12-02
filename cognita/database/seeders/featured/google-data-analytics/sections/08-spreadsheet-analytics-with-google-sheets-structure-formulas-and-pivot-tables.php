<?php

declare(strict_types=1);

return [
    'title' => 'Spreadsheet Analytics with Google Sheets: Structure, Formulas and Pivot Tables',
    'description' => 'This section covers spreadsheet structure, cell referencing, core formulas and functions, sorting and filtering, and pivot tables for exploration and aggregation. Learners finish able to build a clean, auditable analysis sheet in Google Sheets.',
    'lessons' => [
        [
            'title' => 'Spreadsheet Structure, Cell References and Clean Data Entry',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to navigate a spreadsheet using A1-style references, choose between relative, absolute and mixed references correctly, and structure a dataset so that every row is one record.

A spreadsheet is a grid of cells addressed by column letter and row number, so B4 is the cell in column B, row 4. A range is written with a colon, for example A2:D250, and is read as a rectangular block. The active cell controls where a formula lands when you copy or fill it, and this is the single most important thing to understand about reference behaviour.

Relative references shift when copied. Writing =B2*C2 in D2 and filling down to D10 produces =B3*C3, =B4*C4 and so on, which is exactly what you want when each row repeats the same calculation. Absolute references do not shift: a dollar sign before the column letter locks the column, and a dollar sign before the row number locks the row. The mixed form $F$1 locks both, $F1 locks only the column, and F$1 locks only the row. You lock a cell when the formula must keep pointing at one input, such as a tax rate or a lookup table.

Structure matters as much as formula syntax. Best practice is one header row with unique, descriptive names; one row per record; no blank rows or columns inside the table; no merged cells within the data range; consistent data types per column; and no total rows embedded in the table. These rules are not cosmetic. Functions such as SUMIFS, pivot tables and import tools all assume a contiguous rectangular range, and a single merged cell or blank row can silently split the range and produce wrong answers.

Worked example. A sales table has columns in A through F: order_id, date, region, units, unit_price and revenue. You put =D2*E2 in F2 and fill down through F250, giving units multiplied by unit price for every row. You then add a tax rate of 8.25 percent in H1 and compute the tax as =F2*$H$1 in G2, filling down. Without the dollar signs, filling down changes the reference to H2, H3 and onward, producing empty or wrong cells. The dollar signs are what make the rate a single shared input rather than a moving one.

Common mistakes include copying a formula without locking the rate cell, storing numbers as text so that arithmetic fails silently, mixing units within one column, adding subtotal rows inside the data table, and renaming a header without checking that downstream formulas and pivot tables still refer to it.

Practice task. Build a sheet with ten rows of sales data, one header row and six fields, then add a calculated revenue column by formula, add a discount rate in a separate cell, and use it in a second calculated column with locked references. Verify by changing the rate and confirming every row updates.

Check yourself. Why does a locked reference matter when you fill a formula down a column? The correct answer is that without locking, each copied formula reinterprets the reference relative to its new row, so the formula ends up pointing at a different cell and produces a different or empty result.

Next you will build the formulas themselves, moving from simple arithmetic to functions that summarise, look up and test data.
LESSON,
        ],
        [
            'title' => 'Core Formulas and Functions for Analysis in Google Sheets',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write SUM, AVERAGE, COUNT, COUNTA, COUNTIF, SUMIF, IF, ROUND and VLOOKUP formulas, choose the correct variant for counting, and build a small derived-metric sheet without hard-coded numbers.

Every formula in Sheets begins with an equals sign, and every function takes arguments inside parentheses. SUM adds numeric values. AVERAGE divides the sum by the count of numeric cells. COUNT counts only cells that hold numbers, while COUNTA counts any non-empty cell including text, which is the function you want for completeness checks such as =COUNTA(A2:A250). COUNTIF counts cells matching one condition, for example =COUNTIF(C2:C250,"West"), and COUNTIFS handles several conditions, for example =COUNTIFS(C2:C250,"West",D2:D250,">10"). SUMIF and SUMIFS add values where conditions hold, for example =SUMIFS(F2:F250,C2:C250,"West"), which totals revenue for the West region. The difference between COUNTIF and SUMIF is exactly the difference between "how many" and "how much".

Conditional logic uses IF with a condition, a true result and a false result, so =IF(D2>=100,"bulk","standard") classifies an order. ROUND controls displayed precision, =ROUND(AVERAGE(F2:F250),2), but be aware it rounds the display, so apply ROUND inside further calculations when the exact value matters. AVERAGEIF and SUMIFS let you segment without building helper columns, which keeps the sheet clean.

For cross-sheet lookups, VLOOKUP searches a key in the first column of a lookup range and returns a value from a chosen column, for example =VLOOKUP(A2,Regions!A:B,2,FALSE). The final FALSE argument requests an exact match; omitting it gives approximate matching, which returns a silently wrong answer whenever the lookup table is not sorted. XLOOKUP is the modern alternative and is easier to read because you state the return column before the match column, for example =XLOOKUP(A2,Regions!A2:A50,Regions!B2:B50,"Not found"). Errors such as #N/A from a failed lookup should be handled with IFERROR, for example =IFERROR(VLOOKUP(A2,Regions!A:B,2,FALSE),"Unknown").

Worked example. With region in column C and revenue in column F over 249 rows, you want total West revenue and the count of orders above 100 units. West total is =SUMIFS(F2:F250,C2:C250,"West"), which returns 184,320.50. The count of large orders is =COUNTIFS(C2:C250,"West",D2:D250,">100"), which returns 12. You also compute =AVERAGEIF(C2:C250,"West",F2:F250) for 736.25 average order value, then put all three into a labelled summary block so a reviewer can see the definitions next to the numbers.

Common mistakes include using COUNT where COUNTA is needed for non-empty checks, omitting FALSE in VLOOKUP, hard-coding a region name in hundreds of formulas instead of referencing a single input cell, and dividing by a count that includes text or blanks.

Practice task. Create a summary block with six metrics on a sales sheet: total revenue, average order value, order count, count of West orders, total West revenue and count of orders over 100 units. Every metric must use a formula referencing the table, with no hard-coded results.

Check yourself. Your VLOOKUP returns a region name that exists but for the wrong order_id. What is the likely cause? The correct answer is that the FALSE exact-match argument is missing, so the function performed an approximate match against an unsorted lookup table and returned the nearest lower key.

Next you will explore the data interactively with sorting and filtering, and then summarise it with pivot tables.
LESSON,
        ],
        [
            'title' => 'Sorting, Filtering and Pivot Tables for Exploration',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to sort and filter a dataset safely, use the SORT and FILTER functions for live views, build a pivot table with rows, columns and summarised values, and explain why a pivot table is a summary rather than a new dataset.

Sorting reorders rows by one or more columns. Always sort a copy, or use the SORT function to produce a new range, because sorting in place destroys the original row order that other formulas and scripts may depend on. Filtering hides rows that do not meet a condition. Filter views in Sheets are temporary and unsaved by default, which makes them excellent for exploration but dangerous as analysis: if you filter, copy and paste the visible results somewhere else, you must say so, because the pasted table now represents a filtered subset and the row count no longer matches the source. A filtered range can be reproduced with the FILTER function, for example =FILTER(A2:F250,C2:C250="West").

A pivot table is a grouped summary computed on the fly from a source range. You choose rows, columns and values. Rows become the grouping field, columns become a second grouping field, and values become a summarised measure with an aggregation such as SUM, COUNT, AVERAGE, MIN or MAX. Rows and columns can also be switched, and you can add a second value field to compute several measures at once, such as total revenue and average order value per region. Pivot tables also support calculated fields, filters and charts built directly from the pivot.

The key mental model is that a pivot table answers "how does this measure break down across these categories" while leaving the underlying rows untouched. That is why pivot tables are the right tool for exploration and comparison, and why they are the wrong tool when you need a row-level record, such as listing every order above a threshold.

Worked example. A sales table has region, quarter, product and revenue. You insert a pivot with region in rows, quarter in columns and SUM of revenue in values. The result shows West at 412,600 for Q1, 398,200 for Q2, and North at 289,400 and 356,900, making the seasonal dip visible immediately. You then change West revenue to a COUNT of order_id and see 1,842 transactions, then add an average-revenue value field to see 224.10 per order. The three views together answer revenue, volume and price, which is the decomposition from the analytics process section in a single place.

Common mistakes include pivoting a range that includes blank rows or total rows, mixing measures with different units in one values field, treating a pivot as a cleaned dataset to upload elsewhere, and trusting a pivot built on a source with duplicate records without first deduplicating.

Practice task. Build a pivot table from your sales sheet with region in rows, quarter in columns and SUM of revenue in values, then add COUNT of order_id as a second value field. Write two sentences on what the combination of revenue and count tells you about average order value by region.

Check yourself. A pivot table reports 9,412 orders but the source table contains only 4,880 rows. What is happening? The correct answer is that the pivot is counting a different thing than you assumed, most likely counting a column that repeats per order, or the source contains duplicate records, so you must check the value field and the deduplication of the source.

Next you will move from spreadsheets to SQL, where the same thinking is expressed as clauses that execute in a defined order.
LESSON,
        ],
        [
            'title' => 'Spreadsheet Check: Structure, Formulas and Pivots',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight spreadsheet questions, justify each answer, and repair a broken analysis sheet without guessing.

Question one. What does a dollar sign before the column letter do in =F2*$E$1? Answer: it locks the column so that when the formula is copied across columns the reference stays in column E, and the dollar before the row locks row 1, so the rate cell never shifts.
Question two. What is the difference between COUNT and COUNTA? Answer: COUNT counts only cells containing numbers, while COUNTA counts every non-empty cell, including text and errors, so COUNTA is the correct completeness check.

Question three. Why is the FALSE argument required in VLOOKUP? Answer: it forces an exact match; without it the function assumes the lookup table is sorted and returns the closest lower match, which is silently wrong.
Question four. A formula returns #N/A. What are the likely causes? Answer: a lookup key that does not exist in the lookup range, a lookup range that does not include the key column, or a mismatch in text formatting such as trailing spaces or differing case.

Question five. What does SUMIFS do that SUMIF cannot? Answer: SUMIFS applies multiple conditions at once, such as a specific region together with a quantity threshold, while SUMIF supports only one condition.
Question six. Why should you sort a copy rather than the source table? Answer: because in-place sorting destroys the original row order, which can silently invalidate row-position-based references, lookups and any external process that reads the file.

Question seven. What three parts does a pivot table definition consist of? Answer: rows, columns and values, where the values field holds the measure and its aggregation function.
Question eight. Why is a pivot table not a substitute for clean data? Answer: because it summarises whatever it is given; if the source contains duplicates, blanks or mixed units, the summary inherits those problems and hides them.

Common mistakes in self-assessment are choosing a plausible but non-specific answer, and ignoring the second half of each question that asks you to justify.

Practice task. Take a spreadsheet you built earlier or a new one with at least twenty rows, and write one formula or pivot that proves each of your claims about the data. If any claim has no formula behind it, either write the formula or remove the claim.

Check yourself. Which single spreadsheet habit prevents the largest share of downstream errors: locking references, using COUNTA, or filtering before copying? The correct answer is that no single habit dominates; the one that matters most is that every reported number is produced by a formula that references the source range, because that is what makes the result auditable and automatically updatable.

Next you will begin the SQL portion of the programme, starting with the clauses that retrieve and filter rows.
LESSON,
        ],
    ],
];
