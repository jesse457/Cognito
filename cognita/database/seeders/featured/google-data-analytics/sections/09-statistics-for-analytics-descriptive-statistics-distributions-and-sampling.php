<?php

declare(strict_types=1);

return [
    'title' => 'Statistics for Analytics: Descriptive Statistics, Distributions and Sampling',
    'description' => 'This section covers the descriptive statistics every analyst must compute and interpret correctly, how to read distributions and detect skew and outliers, and how sampling method and sample size determine what a conclusion can support.',
    'lessons' => [
        [
            'title' => 'Measures of Centre and Spread: Mean, Median, Mode, Range, Variance and Deviation',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to compute and interpret the mean, median, mode, range, variance and standard deviation, and explain why reporting a measure of spread alongside a measure of centre is essential.

The mean is the arithmetic average, the sum of values divided by the count. It uses every observation, which makes it sensitive to extreme values. The median is the middle value when the data is ordered, and for an even count it is the average of the two middle values, which makes it robust to skew. The mode is the most frequent value and the only centre that works for categorical data.

Spread measures how far values sit from the centre. The range is the difference between maximum and minimum, and it is sensitive to outliers because it uses only two observations. The interquartile range is the difference between the seventy-fifth and twenty-fifth percentiles and describes the middle half of the data, ignoring the tails. Variance is the average squared deviation from the mean, and because it squares the units it is reported in squared units. The standard deviation is the square root of the variance, restoring the original units, which is why it is usually the figure you report.

There are two variance definitions to keep straight. The population variance divides by N and is used when you have the entire population. The sample variance divides by N minus 1 and is used when you have a sample drawn from a larger population. The minus one corrects for the fact that a sample mean already differs slightly from the population mean, and using the population formula on a sample underestimates the spread. In SQL, VAR_POP and VAR_SAMP and their standard deviation counterparts implement both, so you must choose deliberately.

Worked example. Five order values in dollars are 40, 55, 60, 80 and 265. The mean is 500 divided by 5, which is 100. The median is 60. The range is 265 minus 40, which is 225, while the interquartile range is 65 minus 45.5, which is 19.5. The standard deviation of the sample is about 93.5, far larger than the interquartile range would suggest, because the single 265 value dominates the calculation. Reporting only the mean of 100 would tell the stakeholder that the typical order is about 100 dollars, which is false: only one of five orders exceeded 80 dollars. Reporting the median of 60 with an interquartile range of 19.5 is a far more honest summary, and the 265 value is then flagged and investigated as a possible data entry error.

Common mistakes include reporting a mean without any measure of spread, using the population variance on a sample, quoting the range as the spread of a distribution with outliers, and averaging averages across groups without weighting by group size.

Practice task. Compute the mean, median, mode, range, interquartile range, sample variance and sample standard deviation for one numeric field in a dataset you know. Then state which two numbers you would put on a slide and why.

Check yourself. Why does the sample variance divide by N minus 1 rather than N? The correct answer is that the sample mean already absorbs some of the variation from the population mean, so dividing by N understates the true variability; the correction restores an unbiased estimate of the population variance.

Next you will look at the shape of the distribution behind those numbers and how to read it honestly.
LESSON,
        ],
        [
            'title' => 'Distributions and Shape: Reading Histograms, Skew and Outliers',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe the shape of a distribution, use the relationship between mean and median to detect skew, read a histogram and a box plot, and explain why distributional assumptions matter for the analyses you recommend.

A distribution is the pattern of values across a field. Shape tells you how the values are arranged. A symmetric distribution, such as the normal distribution, has tails of similar length and a single central peak, and for it the mean and median are close. A right-skewed or positively skewed distribution has a long tail to the right, typical for income, transaction value and city population, and here the mean sits above the median. A left-skewed distribution has a long tail to the left, typical for exam scores with a ceiling, and the mean sits below the median. A bimodal distribution has two distinct peaks and usually signals two underlying groups mixed together. Uniform distributions are flat, which often means the data was bucketed or rounded.

A histogram displays the distribution by binning values into intervals and plotting counts. Bin choice matters enormously. Too few bins hide structure and too many bins create noise, so a rule of thumb is to start with around ten bins and adjust. Always start the value axis at zero for a count histogram, otherwise differences look larger than they are. A box plot compresses the same information into five numbers: minimum, first quartile, median, third quartile and maximum, with whiskers extending to the most extreme value within 1.5 interquartile ranges and points beyond plotted individually.

Why does shape matter in practice? Many standard procedures assume approximate normality or at least symmetry. The mean and standard deviation describe a symmetric distribution well but describe a skewed one poorly, which is why a median and interquartile range are the right defaults for skewed business metrics. It also affects how you compare groups. Averages can hide that two segments have completely different distributions, and a single outlier can move a mean enough to create a false trend.

Worked example. A field of session durations in minutes has a median of 8 and a mean of 14, so the distribution is right-skewed, and the histogram shows a long thin tail reaching past 90 minutes. The mean is being pulled by a small number of long sessions. The analyst reports the median and the interquartile range, notes that ninety-five percent of sessions finish within 20 minutes, and investigates the tail as a separate question about a small engaged user segment rather than a typical session. A proposed average-time target of 14 minutes is rejected because only a small minority of sessions last that long and optimising to it would distort normal behaviour.

Common mistakes include reading a histogram with an axis that does not start at zero, treating bimodality as noise rather than as a signal of mixed groups, using the mean as the only summary for skewed data, and assuming a normal distribution because the data "looks" roughly bell-shaped in a small sample.

Practice task. Build a histogram and a box plot for one field, describe its shape in two sentences, and state whether you would lead with the mean or the median and why. Then identify one group split that might explain a bimodal pattern.

Check yourself. A field has mean 42 and median 38. What does that tell you about the distribution? The correct answer is that it is right-skewed, because a mean above the median means the upper tail is pulling the average upward, and reporting the median will describe a typical value more faithfully.

Next you will examine how data is collected, because a well-computed statistic from a biased sample still supports the wrong conclusion.
LESSON,
        ],
        [
            'title' => 'Sampling, Bias and Sample Size: Knowing What Your Numbers Can Support',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to distinguish a population from a sample, describe the main sampling methods and the biases attached to each, judge whether a sample size is adequate for a given margin of error, and state honestly what a dataset can and cannot support.

The population is every unit you care about, such as all customers who bought in the year. A sample is the subset you actually observe. A census observes the entire population and eliminates sampling error but is usually impossible or wasteful. Sampling error is the variation you get purely from chance in which units you happened to select, and it shrinks as the sample grows. Bias is systematic error caused by how the sample was chosen or how questions were asked, and it does not shrink with more data. This is the central idea: a large biased sample is still biased, which is why the certificate programme's Process Data from Dirty to Clean course spends real time on sampling bias and statistical power.

Simple random sampling gives every unit an equal chance, which makes it the reference standard. Systematic sampling takes every nth unit from a list, efficient when the list is long and randomly ordered. Stratified sampling divides the population into meaningful subgroups and samples within each, which both guarantees representation and improves precision; it is the right choice when subgroups have very different sizes or behaviours. Cluster sampling samples whole groups, for example entire stores, which is cheaper but less precise. Convenience sampling takes whoever is available, and voluntary response sampling takes whoever chooses to answer; both are prone to strong self-selection bias.

Sample size depends on the variability of the population, the desired precision and the confidence level. The familiar margin of error formula is roughly 1.96 times the standard deviation divided by the square root of n for a 95 percent confidence level, so halving the margin of error requires about four times the sample. A pilot with thirty responses can suggest a direction; it cannot support a confident claim about a precise percentage.

Worked example. A support team wants to estimate mean first-response time. Historical data shows a standard deviation of about four hours. At 95 percent confidence and a target margin of error of half an hour, the required sample is (1.96 times 4, divided by 0.5) squared, which is about 246 responses. The team collects 250 randomly from a list of all tickets in the period, but notices the sample was drawn only from tickets closed in March, and the team's busiest period is November with much longer waits. The sample is therefore biased toward shorter waits, and the fix is to sample across all months with stratification by month rather than to simply add more March tickets.

Common mistakes include assuming a bigger sample fixes bias, treating a convenience survey of loyal customers as representative, quoting a margin of error without stating the confidence level, and accepting self-reported data without considering how respondents differ from non-respondents.

Practice task. Design a sampling plan for a survey question of your own: state the population, the frame, the sampling method, the target sample size with the margin of error you want, and the non-response handling. Then name one way your plan could still be biased.

Check yourself. Why can adding more responses to a biased survey make the conclusion worse rather than better? The correct answer is that bias is systematic and does not shrink with sample size, so a larger sample narrows the confidence interval around a wrong central estimate, which makes the wrong answer look more certain and more persuasive.

Next you will close this section by applying descriptive statistics and sampling judgment to a complete, defensible analysis.
LESSON,
        ],
        [
            'title' => 'Statistics Check: Centre, Spread, Distributions and Sampling',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer eight statistics questions with correct calculations and interpretation, and judge whether a statistical claim from a colleague is defensible.

Question one. Which measure of centre is least affected by extreme values? Answer: the median, because it depends only on the middle of the ordered data rather than on the magnitude of every value.

Question two. Why is the standard deviation preferred over the variance for reporting? Answer: because the variance is in squared units, so taking the square root restores the original unit and makes the number interpretable alongside the mean it describes.

Question three. When do you use the sample variance rather than the population variance? Answer: when you are estimating a population characteristic from a sample, in which case you divide by N minus 1 to correct for the sample mean's own deviation from the population mean.

Question four. A field has mean 100 and median 70. What is the shape of the distribution? Answer: right-skewed, because the mean is pulled above the median by a long upper tail of large values.

Question five. What does a bimodal histogram suggest? Answer: two distinct peaks, which usually indicates two different underlying groups mixed in one field and calls for segmenting the data before drawing conclusions.

Question six. Why start a count histogram's value axis at zero? Answer: because truncating the axis exaggerates the apparent size of differences between bars and can make a minor difference look dramatic.

Question seven. Why does stratified sampling often improve precision? Answer: because it guarantees representation of every subgroup and often reduces within-group variability, so the estimate of the overall population is more accurate than simple random sampling at the same size.

Question eight. Does a large sample eliminate bias? Answer: no, bias is systematic and does not shrink with sample size; only a better sampling method or a correction removes it.

Common mistakes in self-assessment are quoting a formula without interpreting its result, and treating statistical confidence as proof of a causal claim.

Practice task. Take one field from a dataset, write a short statistical profile covering centre, spread, shape and sample considerations, and check whether the sample was drawn in a way that could bias the result. State one limitation explicitly.

Check yourself. A colleague reports that average order value fell from 82 to 74 dollars with a sample of 40 orders per month. What is the most important criticism? The correct answer is that the sample is too small to support a precise conclusion about an eight dollar difference without a stated margin of error, and the analyst should report the uncertainty rather than the point estimate alone.

Next you will take these statistical habits, together with the process, spreadsheet, SQL and preparation material, into the later sections of the programme where visualisation, storytelling and the capstone case study are built.
LESSON,
        ],
    ],
];
