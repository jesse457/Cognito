<?php

declare(strict_types=1);

return [
    'title' => 'SQL for Analytics: SELECT, WHERE, GROUP BY and ORDER BY',
    'description' => 'This section covers the core SQL clauses for analytical work: selecting and filtering rows, sorting results, aggregating with GROUP BY and HAVING, and understanding logical versus physical execution order.',
    'lessons' => [
        [
            'title' => 'SELECT, FROM and the Shape of an Analytical Query',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write a SELECT statement that names the columns you need, use aliases to make output readable, and explain how the FROM clause relates tables to each other.

SQL is declarative. You state what you want rather than the steps to get it, and the database's query planner decides the execution strategy. A minimal query has a SELECT clause listing output columns and a FROM clause naming the table or tables to read. SELECT * returns every column, which is convenient for exploration and poor practice for production work because it breaks when the schema changes and makes the query's meaning ambiguous. Name your columns explicitly.

Aliases give names to columns and expressions. Using AS you can write SELECT SUM(revenue) AS total_revenue FROM sales, and the alias becomes the column heading in the result and the reference in later clauses. Table aliases shorten long names and are essential when you work with more than one table: SELECT o.order_date, c.customer_name FROM orders o JOIN customers c ON o.customer_id = c.customer_id reads far more clearly than repeating full table names.

The FROM clause can read from a single table, several joined tables, or a subquery in parentheses that behaves like a derived table. Selecting from a subquery in the FROM position lets you aggregate first and then treat the result as a clean input for the next step, which is a pattern you will use constantly in later lessons.

Worked example. A sales table has columns order_id, order_date, customer_id, region, product, units and revenue. A first query selects the useful fields: SELECT order_id, order_date, region, product, units, revenue FROM sales. You then refine it to compute a gross margin per order using a table alias for the orders table: SELECT o.order_id, o.order_date, o.revenue * 0.35 AS gross_margin FROM sales o WHERE o.region = 'West'. Because the alias is defined in FROM, it can be referenced in SELECT, and because gross_margin is named, the output is self-documenting for whoever reads the output later.

Common mistakes include leaving SELECT * in a query you intend to reuse, forgetting that identifiers in some dialects are case-insensitive while string values are compared exactly, and using a reserved word such as order as a table name without quoting it. Another is assuming the order of columns in the output is meaningful, since only ORDER BY guarantees an order.

Practice task. Write three queries against a table of your choice: one that selects named columns, one that uses a table alias, and one that computes a derived value with a column alias such as unit price times quantity. Run each and confirm the output headings match what you intended.

Check yourself. Why is SELECT * risky in a query you plan to run again next month? The correct answer is that it makes the output depend on the current table structure, so if a column is added, dropped or reordered the same query returns different data, and anything downstream that reads it silently changes with it.

Next you will filter rows with WHERE and control the order of results with ORDER BY.
LESSON,
        ],
        [
            'title' => 'WHERE Filtering and ORDER BY Sorting',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to filter rows with comparison, logical and pattern operators, handle NULL correctly, and sort results deterministically with ORDER BY including secondary sort keys.

The WHERE clause filters rows before grouping and aggregation. It supports comparisons with =, <> or !=, <, <=, > and >=, and the logical operators AND, OR and NOT. Parentheses matter: WHERE region = 'West' AND units > 10 OR revenue > 5000 is evaluated as region = 'West' AND (units > 10) OR (revenue > 5000), because AND binds more tightly than OR. When you combine them, always write explicit parentheses so the intent is unambiguous.

Three operators handle sets and patterns. IN matches any value in a list, for example WHERE region IN ('West','North'), which is far more readable than a chain of ORs. BETWEEN selects an inclusive range, for example WHERE revenue BETWEEN 100 AND 500, which includes both endpoints, unlike two separate comparisons. LIKE matches text patterns with the percent sign for any sequence and the underscore for a single character, so WHERE customer_email LIKE '%@example.com' finds test accounts, and WHERE product LIKE 'Bike%' finds every product beginning with Bike.

NULL means unknown, not zero and not empty string. Any comparison with NULL using = or <> yields unknown, so the row is excluded. To test for missing values you must write WHERE discount IS NULL or WHERE discount IS NOT NULL. This is one of the most common sources of a quietly wrong row count, especially when a report expects a filter to include a default behaviour.

ORDER BY sorts the result set. It defaults to ascending, and DESC reverses it. You can sort by multiple keys, for example ORDER BY region ASC, revenue DESC, which sorts by region and then ranks the highest revenue first inside each region. Adding a unique tiebreaker as the final sort key, such as ORDER BY revenue DESC, order_id, makes the result deterministic. LIMIT caps the number of rows returned, and in BigQuery you can also use LIMIT to reduce bytes scanned when you only need the biggest values.

Worked example. You want the ten highest value orders in the West region from 2025 where the customer email is a genuine address. The query reads SELECT order_id, customer_id, revenue FROM sales WHERE region = 'West' AND order_date >= '2025-01-01' AND order_date < '2026-01-01' AND customer_email NOT LIKE '%@example.com' AND discount IS NOT NULL ORDER BY revenue DESC, order_id LIMIT 10. Because the email test is written as NOT LIKE with the percent prefix, it excludes every test-domain account rather than only those ending exactly with that domain.

Common mistakes include writing discount = NULL instead of IS NULL, omitting parentheses around mixed AND and OR conditions, assuming a missing value sorts first or last in a particular way without checking, and returning an unordered result and then treating the row order as meaningful.

Practice task. Write three filtered queries on one table: one combining two conditions with AND, one using IN with three values, and one using LIKE to find a pattern. Then add a two-key ORDER BY and confirm the ordering is stable across two runs.

Check yourself. A query with WHERE discount IS NOT NULL returns fewer rows than expected. Why might that be correct? The correct answer is that rows where discount was never recorded hold NULL, and NULL is genuinely unknown rather than zero, so excluding them is a deliberate choice that should be stated in the analysis; if a zero discount should count, the filter must explicitly allow it.

Next you will aggregate rows into groups and filter the groups themselves with HAVING.
LESSON,
        ],
        [
            'title' => 'GROUP BY, Aggregates and HAVING',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to aggregate rows into groups, use COUNT, COUNT DISTINCT, SUM, AVG, MIN and MAX correctly, and explain the difference between filtering rows with WHERE and filtering groups with HAVING.

GROUP BY collapses rows that share the same values in the grouping expression and applies aggregate functions to each group. The rule that governs every group query is that every column in the SELECT list must either appear in the GROUP BY clause or be wrapped inside an aggregate function. A query that selects order_date alongside SUM(revenue) grouped only by region is invalid in standard SQL because the engine cannot know which date to show for a group with many dates.

The aggregate functions behave differently in ways that matter. COUNT(column) counts rows where that column is non-null, while COUNT(*) counts rows regardless of nulls, so COUNT(*) is the right choice for a simple row count. COUNT(DISTINCT customer_id) counts unique customers, which is the correct measure for "how many customers bought something" when a customer may have many orders. SUM and AVG ignore nulls, so AVG of a column with ten nulls among twenty rows divides by ten, not twenty. MIN and MAX work on both numbers and text, and on dates.

WHERE filters individual rows before grouping. HAVING filters the grouped results after aggregation, so it can reference aggregate functions: WHERE revenue > 100 GROUP BY region HAVING SUM(revenue) > 1000000 keeps only regions whose surviving rows total more than a million. Use WHERE for row-level conditions and HAVING for group-level conditions, because filtering early with WHERE reduces the amount of data aggregated and is usually faster.

ORDER BY sorts the final grouped output, typically by the aggregate that carries the argument, such as ORDER BY total_revenue DESC.

Worked example. A question asks which regions have the most revenue and how many distinct customers contribute. The query reads SELECT region, COUNT(DISTINCT customer_id) AS unique_customers, COUNT(*) AS order_count, SUM(revenue) AS total_revenue, ROUND(AVG(revenue), 2) AS avg_order_value FROM sales WHERE order_date >= '2025-01-01' GROUP BY region HAVING COUNT(*) > 100 ORDER BY total_revenue DESC. West returns 4,812 unique customers across 9,930 orders with 2,884,500 total revenue, an average order value of 290.39. The HAVING clause removes small regions with fewer than a hundred orders, because a regional total built on a handful of transactions is not comparable to one built on thousands.

Common mistakes include using COUNT instead of COUNT DISTINCT for unique entity counts, putting a group-level condition in WHERE and getting an error, averaging averages without weighting by group size, and forgetting that ORDER BY on an aliased aggregate depends on the dialect supporting aliases in that position.

Practice task. Write one GROUP BY query that returns, per region, the number of orders, the number of unique customers, total revenue and average order value, filtered to 2025, ordered by total revenue descending. Add a HAVING clause that keeps only regions with more than 50 orders and note how many rows disappear.

Check yourself. Why does COUNT(DISTINCT customer_id) usually differ from COUNT(*) in an orders table? The correct answer is because one customer can place many orders, so COUNT(*) counts transactions while COUNT(DISTINCT customer_id) counts the people who made them, and the two answer different questions about reach.

Next you will combine tables with JOINs, which is where most real analysis complexity begins.
LESSON,
        ],
        [
            'title' => 'SQL Basics Check: SELECT, WHERE, GROUP BY and ORDER BY',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight SQL fundamentals questions, justify each answer with SQL syntax, and correct a broken query before it returns a misleading number.

Question one. In what order do the main clauses of a SELECT query execute logically? Answer: FROM, then WHERE, then GROUP BY, then HAVING, then SELECT, then ORDER BY, then LIMIT, although the physical plan may reorder work for performance.
Question two. Why avoid SELECT * in a reusable query? Answer: the output then depends on the current table structure, so schema changes silently alter results and the query no longer states what it means.

Question three. How do you test for a NULL value correctly? Answer: with WHERE column IS NULL or WHERE column IS NOT NULL, because = NULL and <> NULL evaluate to unknown and never behave as expected.
Question four. What is the difference between COUNT(*) and COUNT(column)? Answer: COUNT(*) counts every row including those where the column is null, while COUNT(column) counts only rows where that column holds a value.

Question five. When must you use HAVING rather than WHERE? Answer: when the condition applies to an aggregate over a group, for example HAVING SUM(revenue) > 1000000, because WHERE is applied before grouping and cannot see aggregates.
Question six. Why does a query selecting an ungrouped column alongside aggregates fail? Answer: standard SQL requires every selected column to be functionally dependent on the grouping, so the engine refuses to guess which value to show for a group containing many.

Question seven. Why add a unique tiebreaker as the final ORDER BY key? Answer: because rows with equal sort values have no guaranteed order between runs, and a deterministic sort makes pagination and repeated runs consistent.
Question eight. How do you write a range filter that includes both endpoints? Answer: with BETWEEN, for example WHERE revenue BETWEEN 100 AND 500, which is inclusive at both ends, or with two explicit comparisons.

Common mistakes in self-assessment are choosing a technically true answer without giving the syntax, and forgetting that string comparisons and null handling are where most real query errors live.

Practice task. Take a table you know and write one query that filters with WHERE and IN, one that aggregates with GROUP BY and COUNT DISTINCT, and one that filters groups with HAVING. Run all three and write one sentence on each result, including the row count.

Check yourself. A GROUP BY query returns one row per order rather than one row per region. What is the most likely cause? The correct answer is that the grouping expression is missing or wrong, so every order forms its own group; also confirm that the region column is genuinely included in GROUP BY and not only in the SELECT list.

Next you will learn to combine data across tables with JOINs, and how cardinality determines whether the result is correct.
LESSON,
        ],
    ],
];
