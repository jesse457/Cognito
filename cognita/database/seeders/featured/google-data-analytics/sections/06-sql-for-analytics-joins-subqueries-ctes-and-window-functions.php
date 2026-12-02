<?php

declare(strict_types=1);

return [
    'title' => 'SQL for Analytics: JOINs, Subqueries, CTEs and Window Functions',
    'description' => 'This section covers inner and outer joins, join cardinality, scalar and table subqueries, common table expressions, and window functions with PARTITION BY, ORDER BY and ROW_NUMBER for advanced analytical queries.',
    'lessons' => [
        [
            'title' => 'JOINs: Types, Keys and Cardinality',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to choose between inner, left, right, full outer and cross joins, predict the row count of a join before running it, and recognise the fan-out trap that inflates measures.

A JOIN combines columns from two or more tables using a condition that matches rows. The condition normally links a foreign key to a primary key, for example ON o.customer_id = c.customer_id, which is called an equijoin. An inner join returns only rows where a match exists in both tables. A left outer join returns every row from the left table and fills unmatched right-hand columns with NULL. A right outer join does the mirror image, and a full outer join returns all rows from both sides with NULLs where no match exists. A cross join returns every combination of rows and is rarely what you want, though it is occasionally used deliberately to build a complete grid of dates against regions.

Cardinality is the number of rows each side contributes to a match, and it determines the output row count. A one-to-one join preserves the left row count. A one-to-many join multiplies each left row by the number of matching right rows. A many-to-many join multiplies both sides and frequently produces a Cartesian explosion, which is why production schemas introduce a junction table to model it.

The fan-out trap is the most important thing to watch. If several orders match one customer and you join orders to customers while also joining a line-items table, the item rows are duplicated once per order and once per customer, and any SUM over item values is multiplied. Guard against it by aggregating to the level you need before joining, and by checking row counts at each step: count the left table, count the join result, and confirm the relationship is what you expected.

Worked example. The query reads SELECT c.region, SUM(o.revenue) AS revenue, COUNT(DISTINCT o.order_id) AS orders FROM customers c JOIN orders o ON c.customer_id = o.customer_id GROUP BY c.region ORDER BY revenue DESC. Customers with no orders are excluded by the inner join, which is correct if you want revenue by region. Changing it to a LEFT JOIN keeps those customers, producing a NULL revenue for their region, and you then decide whether to keep or exclude them. If a customer table contained two rows for the same customer_id, revenue would double, which is why you check uniqueness of the join key first.

Common mistakes include using an inner join when unmatched rows must be preserved, joining on a non-unique column, summing duplicated measures after a fan-out, and assuming a join cannot change the row count when it certainly can.

Practice task. Build three queries on a sales and customers dataset: an inner join, a left join from customers, and a version with an extra one-to-many table. Count rows before and after each join and write one sentence explaining each change.

Check yourself. Why does COUNT(DISTINCT o.order_id) protect a total from fan-out when SUM(o.revenue) does not? The correct answer is that DISTINCT collapses the duplicated order identifiers back to unique values, so the count stays correct, whereas SUM still adds the same revenue repeatedly and remains inflated.

Next you will build multi-step logic with subqueries and common table expressions.
LESSON,
        ],
        [
            'title' => 'Subqueries and Common Table Expressions for Multi-Step Logic',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write a scalar subquery, a table subquery, a correlated subquery and a common table expression, and choose the right construct for a multi-step analytical question.

A subquery is a query nested inside another query. A scalar subquery returns one value and can appear wherever a single value is expected, for example WHERE revenue > (SELECT AVG(revenue) FROM sales WHERE region = 'West'), which filters to above-average West orders without hard-coding a number. A table subquery returns rows and sits in the FROM clause, where it behaves like a temporary derived table: SELECT * FROM (SELECT region, SUM(revenue) AS revenue FROM sales GROUP BY region) t WHERE t.revenue > 100000. A correlated subquery refers to the outer query's rows, so it is evaluated once per row, for example SELECT customer_id FROM orders o WHERE EXISTS (SELECT 1 FROM refunds r WHERE r.order_id = o.order_id), which finds customers with at least one refund. EXISTS usually outperforms IN for this pattern because it stops at the first match.

A common table expression, written with WITH, names a query and lets you reference it like a table. It is the cleanest way to express staged logic, because each stage reads as a sentence. You can chain several CTEs, and earlier ones can be referenced by later ones.

Worked example. The business question is which regions have above-average revenue per order. The query reads WITH regional AS (SELECT region, COUNT(*) AS orders, SUM(revenue) AS revenue FROM sales WHERE order_date >= '2025-01-01' GROUP BY region), overall AS (SELECT SUM(revenue) / COUNT(*) AS avg_order FROM sales WHERE order_date >= '2025-01-01') SELECT r.region, r.orders, ROUND(r.revenue / r.orders, 2) AS avg_order FROM regional r CROSS JOIN overall o WHERE r.revenue / r.orders > o.avg_order ORDER BY avg_order DESC. The first CTE aggregates by region, the second computes the global benchmark, and the final SELECT compares them. Using CTEs here is clearer than nesting the same logic three levels deep, and each piece can be tested independently.

Common mistakes include correlated subqueries that run once per row over millions of rows, mixing a scalar subquery where a table is needed, forgetting that a CTE is a query result and not a physical table, and referencing a CTE defined after the one that uses it.

Practice task. Write one query in three forms: a scalar subquery, a table subquery and a CTE, each answering the same question about above-average revenue per region. Compare their readability and note which you would keep in production.

Check yourself. Why is a CTE generally preferable to deeply nested subqueries in an analysis script? The correct answer is that named stages can be read, tested, commented and debugged in isolation, whereas nested subqueries force you to reason about several levels of parentheses at once and make it easy to misplace one condition.

Next you will use window functions, which compute across rows without collapsing the result set.
LESSON,
        ],
        [
            'title' => 'Window Functions: PARTITION BY, ORDER BY and ROW_NUMBER',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to compute running totals, rankings and period comparisons with window functions, explain what PARTITION BY and ORDER BY do inside OVER, and understand when a window function beats GROUP BY.

A window function performs a calculation across a set of rows related to the current row without collapsing them. The keyword OVER defines the window. Inside OVER, PARTITION BY splits the rows into independent groups, just like GROUP BY, but the rows are all retained. ORDER BY sets the sequence within each partition, which is what makes running totals and rankings possible.

The most useful functions for analysis are SUM() OVER for cumulative values, ROW_NUMBER() for a distinct sequence, RANK() and DENSE_RANK() for rankings with ties, and LAG and LEAD for period-over-period comparisons. ROW_NUMBER always produces a unique sequence even when values tie, RANK leaves gaps after ties, and DENSE_RANK does not. LAG(revenue, 1) returns the previous row's value and is the standard way to compute change from the prior period.

Worked example. To compute revenue per customer ordered by date with a running total and a rank within region, the query reads SELECT order_date, region, customer_id, revenue, SUM(revenue) OVER (PARTITION BY customer_id ORDER BY order_date) AS running_total, RANK() OVER (PARTITION BY region ORDER BY revenue DESC) AS revenue_rank, revenue - LAG(revenue) OVER (PARTITION BY customer_id ORDER BY order_date) AS change_from_prior FROM sales ORDER BY customer_id, order_date. The frame of the SUM defaults to the unbounded preceding rows through the current row, which is exactly the running total you want. If you need a moving average over the last three rows instead, you specify ROWS BETWEEN 2 PRECEDING AND CURRENT ROW.

The critical distinction: GROUP BY reduces many rows to one summary row, while a window function keeps every row and adds context. If you need the detail row and the summary side by side, a window function is the right tool, and where you need both a detail and an aggregate at the same time, a window function avoids the awkward self-join.

Common mistakes include forgetting OVER entirely, assuming PARTITION BY sorts the output when it only defines the calculation window, expecting RANK to produce consecutive integers when there are ties, and using a window function in a WHERE clause, which is illegal because the window is computed after filtering.

Practice task. Write one query that returns each order with its running revenue total for that customer, its revenue rank within its region, and the change from the customer's prior order. Explain in one sentence why a window function is better here than a self-join.

Check yourself. What is the difference between RANK and DENSE_RANK when two rows tie for first place and a third row comes next? The correct answer is that RANK gives the third row rank three because it leaves a gap after the tie, while DENSE_RANK gives it rank two because it assigns the next rank without gaps.

Next you will put these SQL skills to work on the practical problem of preparing and cleaning real datasets.
LESSON,
        ],
        [
            'title' => 'Advanced SQL Check: JOINs, Subqueries, CTEs and Windows',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight advanced SQL questions, justify each with the syntax involved, and diagnose a query that returns inflated totals.

Question one. What does a LEFT JOIN return that an INNER JOIN drops? Answer: rows from the left table that have no match in the right table, with the right-hand columns filled with NULL.

Question two. What is fan-out and how do you detect it? Answer: fan-out is the multiplication of rows caused by a one-to-many or many-to-many join, which duplicates measures; you detect it by counting rows in the source table and in the join result and comparing against the expected cardinality.

Question three. How do you aggregate before joining to avoid multiplying a measure? Answer: aggregate the many-side table to the grain you need in a subquery or CTE first, then join that one-row-per-key result to the other table.

Question four. What is the difference between a scalar subquery and a table subquery? Answer: a scalar subquery returns exactly one value and can appear in a comparison, while a table subquery returns rows and must sit in the FROM clause.

Question five. When is EXISTS preferable to IN? Answer: in correlated anti-join patterns such as finding rows with no matching child, because EXISTS can stop at the first match and often avoids null-related surprises with NOT IN.

Question six. What does PARTITION BY do inside OVER? Answer: it divides the rows into independent calculation groups, the same way GROUP BY would, but every original row is still returned.

Question seven. Why can you not use a window function in WHERE? Answer: because filtering happens before window functions are evaluated; you must compute the window in a subquery or CTE and filter on the result.

Question eight. How do RANK and DENSE_RANK differ? Answer: RANK leaves gaps after ties so the next rank skips values, while DENSE_RANK continues with the next integer without gaps.

Common mistakes in self-assessment are describing behaviour without naming the clause or function responsible, and assuming a join preserves row counts.

Practice task. Write a query with a CTE, a join and one window function that answers a business question end to end. Then deliberately create a fan-out by removing the pre-aggregation and record how the total changes, so you have seen the error happen once.

Check yourself. Your joined query reports 2.5 times the revenue of the source table. Which single check identifies the cause fastest? The correct answer is counting rows in the source table versus rows in the join result and checking the join key for uniqueness in the right-hand table, because a factor greater than one can only come from row multiplication.

Next you will focus on data preparation, the stage where most analysis errors are either prevented or created.
LESSON,
        ],
    ],
];
