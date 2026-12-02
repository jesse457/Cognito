<?php

declare(strict_types=1);

return [
    'title' => 'Inferential Statistics and Hypothesis Testing',
    'description' => 'This section covers the reasoning tools that let a small sample stand in for a whole population: sampling, uncertainty, confidence intervals and hypothesis tests.',
    'lessons' => [
        [
            'title' => 'From a Sample to a Population',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to distinguish a population from a sample, judge whether a sample is representative, and name the main sources of sampling bias.

A population is every unit you care about, such as every transaction in a year. A sample is the subset you actually observe. Descriptive statistics summarise what you saw; inferential statistics uses that sample to say something about the population, with an explicit statement of how confident you are.

A worked example: if the average order value in a sample of 500 recent orders is 34 dollars and 52 dollars, the sample mean is 43 dollars, and that is your estimate of the population mean. If the sample was taken only from one weekday, however, the estimate is biased, because weekend behaviour differs.

The main biases are undercoverage, when some part of the population is missing, non-response, when the people who answer differ from those who do not, and voluntary response, when the loudest respondents answer first.

Common mistakes include presenting a sample statistic as if it were a population fact and treating a convenience sample as if it were random.

Practice by writing down the sampling method for three datasets you use at work and naming the bias you suspect in each.

Check yourself: why does a larger sample reduce random error but not bias? Because the correct answer is that a larger sample only narrows the range of plausible values, it does not fix a systematically wrong selection method.

Next, you will attach a margin of error to your estimates.
LESSON,
        ],
        [
            'title' => 'Confidence Intervals and the Margin of Error',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to compute a confidence interval for a mean or a proportion, and explain what a 95 percent confidence interval does and does not mean.

A confidence interval is an estimated range that the true population parameter falls into with a stated level of confidence. For a mean you take the sample mean and add and subtract the margin of error, which is the critical value times the standard error. The standard error falls as the sample grows, which is why a bigger sample produces a narrower interval.

A worked example: a sample mean of 43 dollars with a standard error of 1.8 dollars and a 95 percent critical value of 1.96 gives a margin of error of about 3.53 dollars, so the interval runs from 39.47 to 46.53 dollars.

The correct interpretation is precise: if you repeated the sampling many times and built an interval each time, about 95 percent of those intervals would contain the true mean. It does not mean there is a 95 percent probability that this fixed parameter lies in this interval.

Common mistakes include saying that 95 percent of the data falls inside the interval and confusing the confidence level with the sample size needed.

Practice by computing intervals for two sample sizes and writing a one-sentence explanation of the interval for a non-technical reader.

Check yourself: what happens to the margin of error when the sample size quadruples? It is halved, because the correct answer is that the standard error falls with the square root of the sample size.

Next, you will use those intervals to make decisions with a formal test.
LESSON,
        ],
        [
            'title' => 'Hypothesis Tests and the p-Value',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to state a null and an alternative hypothesis, compute a test statistic, and interpret a p-value correctly.

A hypothesis test compares the data against a null hypothesis, usually that there is no effect or no difference. The alternative hypothesis states the effect you suspect. You calculate a test statistic, convert it to a p-value, and compare that value with a significance level such as 0.05.

A worked example: testing whether a new checkout flow changes the mean order value. The null hypothesis says the mean is 43 dollars and the alternative says it differs. With a test statistic of 2.1 the p-value is about 0.036, which is below 0.05, so you reject the null and report that the change is unlikely to be chance alone.

The p-value is the probability of seeing data at least as extreme as what you observed, assuming the null hypothesis is true. It is not the probability that the null hypothesis is true, and it is not the probability that your result is correct.

Common mistakes include treating a p-value of 0.04 as meaning there is a 4 percent chance you are wrong, and running many tests without correcting for multiple comparisons.

Practice by writing the null and alternative hypotheses for a question about churn, average delivery time and refund rate, then run each test in a spreadsheet.

Check yourself: what does a small p-value tell you? It says the data would be unlikely under the null hypothesis, and the correct answer is that it is evidence against the null, not proof that it is false.

Next, you will look at the errors that any test can make.
LESSON,
        ],
        [
            'title' => 'Check Yourself: Inferential Statistics',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to interpret tests confidently and avoid the standard misreadings.

Check yourself, question one: what is the population in an analysis of last quarter transactions? The correct answer is every transaction in the quarter, not only the ones analysed.

Check yourself, question two: why is a 95 percent confidence interval not a statement about the data? The correct answer is that it is a statement about repeated sampling, and 95 percent of such intervals would cover the true mean.

Check yourself, question three: what is a type one error? The correct answer is rejecting a true null hypothesis, which is a false alarm.

Check yourself, question four: what is a type two error? The correct answer is failing to reject a false null hypothesis, which is a missed effect.

Check yourself, question five: how do you reduce the chance of a type one error? The correct answer is to lower the significance level, such as using 0.01 instead of 0.05.

Check yourself, question six: why does a larger sample narrow a confidence interval? The correct answer is that the standard error falls as the square root of the sample size.

Practice by explaining in two sentences why a p-value of 0.03 does not mean there is a 3 percent chance the result is a fluke.

Next, you will turn your findings into charts and a story people can act on.
LESSON,
        ],
    ],
];
