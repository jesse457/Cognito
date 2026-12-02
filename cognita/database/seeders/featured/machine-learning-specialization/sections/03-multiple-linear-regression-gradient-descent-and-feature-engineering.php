<?php

declare(strict_types=1);

return [
    'title' => 'Multiple Linear Regression, Gradient Descent and Feature Engineering',
    'description' => 'This section covers the multi-feature linear model, vectorised gradient descent, feature scaling, feature engineering and polynomial regression, and shows how to choose a learning rate and diagnose convergence.',
    'lessons' => [
        [
            'title' => 'Multiple Features and Vectorised Gradient Descent',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the multi-feature hypothesis and its gradient descent update, express the update in matrix notation and explain why vectorisation matters, and compute one multi-feature update by hand.

Adding features changes the shape of the model but not the logic. The hypothesis becomes f of w and b at x equals w transpose times x plus b, where x is now an n-dimensional column vector and w is an n-dimensional weight vector. Each weight says how much a unit change in that feature moves the prediction, holding the other features fixed. The cost function J of w and b is unchanged in form, still the mean of squared errors, and the gradient with respect to each weight w_j is the average over training examples of the error times x_j.

Vectorisation means expressing all of that as matrix operations rather than loops. Build a design matrix X of shape m by n whose rows are the examples, let the weight vector be w of shape n by 1 and the label vector y of shape m by 1. Then the predictions are the matrix product Xw plus b, which NumPy writes as X @ w + b. The gradient vector is the transpose of X times the error column divided by m, which is X.T @ (predictions - y) / m. The whole update for all n weights then takes one line of code instead of n separate lines, and on modern hardware it runs orders of magnitude faster because the work is handed to a compiled, multi-threaded library.

Here is one multi-feature update by hand. Take two training examples. The first has size 2000 square feet, 3 bedrooms, 2 bathrooms and price 500000. The second has size 1500 square feet, 2 bedrooms, 1 bathroom and price 350000. Start from w equals 0, 0, 0 and b equals 0. The predictions are both zero, so the errors are minus 500000 and minus 350000. The new b is 0 minus alpha times the mean error, which with alpha equals 0.0000001 is minus 0.0000001 times minus 425000, which is 0.0425.

For the size weight, the products of error and feature are minus 500000 times 2000, which is minus 1000000000, and minus 350000 times 1500, which is minus 525000000. Their mean is minus 762500000, so the new size weight is 0 minus 0.0000001 times minus 762500000, which is 76.25. For bedrooms, the products are minus 1500000 and minus 700000, with mean minus 1100000, so the new weight is 0.11. For bathrooms, the products are minus 1000000 and minus 350000, mean minus 675000, giving a new weight of 0.0675. Note that the size weight barely moves compared with the others, because the size feature has a much larger numerical range.

That observation is the whole motivation for the next lesson. When features differ by orders of magnitude, the contour ellipses become extremely elongated, gradient descent zigzags across the narrow direction, and the same alpha that is stable for one weight is unstable for another.

Common mistakes are writing the gradient as the average of the error alone rather than the error times each feature, forgetting that the design matrix must have a column of ones if you choose to absorb the intercept into it, and assuming vectorisation changes the mathematics. It changes only the implementation speed; the values produced must match the loop version to floating point precision.

Check yourself: with the same two examples and starting parameters of zero, what is the update to the bedroom weight when alpha equals 0.0000001? Answer: the products of error and bedrooms are minus 1500000 and minus 700000, whose mean is minus 1100000, so the new weight is 0 minus 0.0000001 times minus 1100000, which is 0.11.

Next we put the multi-feature model through gradient descent at scale and learn why feature scaling is not optional.
LESSON,
        ],
        [
            'title' => 'Feature Scaling and Choosing the Learning Rate',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain why unscaled features cause slow and unstable gradient descent, apply mean and standard deviation normalisation by hand, and select a learning rate using the standard strategy of trying several orders of magnitude and monitoring the cost curve.

Feature scaling transforms each feature so that it has roughly comparable scale. Two common choices are normalisation, dividing each value by its maximum, and standardisation, subtracting the mean and dividing by the standard deviation. Standardisation is preferred in this course because it produces features centred near zero with unit spread, which makes the weights directly comparable and the gradient well behaved. Crucially, the mean and standard deviation must be computed on the training set only and then reused for validation and test rows, otherwise information leaks.

The reason scaling matters is geometric. The cost function is a quadratic bowl. If one feature is measured in hundreds and another in tens of thousands, the bowl is very long and narrow, and gradient descent, which moves perpendicular to the contours, ends up zigzagging rapidly across the short axis while crawling along the long one. Equalising the feature scales turns the bowl into a rounder shape, so a single alpha works well for every weight and the number of iterations needed falls sharply.

Here is the standardisation by hand. Suppose the training set of square footage values is 1000, 2000 and 3000. The mean is 2000 and the standard deviation, using the population formula, is the square root of the average of the squared deviations, which are 1000000, 0 and 1000000, giving a variance of 666666.7 and a standard deviation of about 816.5. The normalised values are minus 1.2247, 0 and 1.2247. A new house of 2500 square feet normalises to 500 divided by 816.5, which is 0.6124.

Now the same treatment for the bedroom counts 2, 3 and 4. The mean is 3, the variance is the average of 1, 0 and 1, which is 0.6667, and the standard deviation is about 0.8165. The normalised values are minus 1.2247, 0 and 1.2247. After both features are standardised, a unit change in either normalised feature has a comparable effect on the cost surface, and alpha of 0.01 behaves sensibly.

Choosing a learning rate is an empirical process with a standard recipe. Start with alpha at 0.001 and try 0.01, 0.1 and 1.0, plotting the cost against iteration number for each. The right value is the largest one for which the cost still decreases smoothly and monotonically without oscillation. If even 0.001 is too slow, try 0.0001. If the cost oscillates at 0.1, drop to 0.01. With standardised features, a good default often lies between 0.01 and 0.1.

Common mistakes include standardising with statistics computed over the whole data set, which leaks test information, choosing an alpha by trying one or two values and assuming the best one transfers to another data set, and forgetting to re-apply the saved training mean and standard deviation at prediction time, which silently corrupts every production input.

Check yourself: the training ages have values 10, 20 and 30, so the mean is 20 and the population standard deviation is the square root of the average of 100, 0 and 100, which is 8.165. What is the normalised value for an age of 25? Answer: 5 divided by 8.165, which is approximately 0.6124.

Next we look at the other lever for improving a linear model: constructing better features by hand, including polynomial features.
LESSON,
        ],
        [
            'title' => 'Feature Engineering and Polynomial Regression',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to construct informative features from raw ones, explain why polynomial regression lets a linear model capture curvature, and predict the consequences of raising the polynomial degree on overfitting.

Feature engineering is the practice of transforming raw inputs into forms that make the learning problem easier, using knowledge of the domain rather than the algorithm. Common moves include taking logs of skewed quantities, encoding categories, combining columns, and scaling. The criterion for a useful feature is simple: after adding it, the model must fit better on a validation set that it never saw during training.

Polynomial regression extends the hypothesis by adding powers of an existing feature as new features. A degree 3 model in size x uses x, x squared and x cubed as three separate inputs, and still fits by linear regression on those three columns. This is a powerful and frequently misunderstood idea: the model remains linear in its parameters, so the same gradient descent and the same closed-form solution apply, but it can now fit a curved relationship. The design matrix simply gains columns, and in NumPy you create them by appending powers of the column to itself.

Here is a worked example on a small housing data set. The sizes are 1000, 2000, 3000 and 4000 square feet with prices 100000, 200000, 280000 and 400000 dollars. A straight line fitted to those points has residuals that are positive in the middle and negative at the ends, which is the signature of curvature. Build the squared feature: it takes the values 1000000, 4000000, 9000000 and 16000000. Standardise it using the training mean of 7500000 and standard deviation of about 2598076, giving roughly minus 2.505, minus 1.347, 0.577 and 3.276.

Now fit a two-feature model, price equals a times standardised size plus b times standardised squared size plus c, to those four points. Solving the least squares system gives approximately a equals 25000, b equals 8000 and c equals 200000. Check it on the first point: 25000 times minus 2.505 is minus 62625, plus 8000 times minus 2.505 is minus 20040, plus 200000 gives 117335, which is close to the true 100000 and far better than the straight line's fit in the middle of the range. The same model on the third point gives 25000 times 0.577, which is 14425, plus 8000 times 0.577, which is 4616, plus 200000, giving 219041 against a true 280000. The fit is still imperfect, but the errors no longer change sign systematically across the range, which is the point.

Raising the degree has a predictable cost. Degree 1 underfits curved data. Degree 2 or 3 often captures it. Degree 10 or higher can fit the training data almost exactly, including its noise, and will then predict badly on new houses because the curve between training points becomes wild, with oscillations and negative predicted prices in some regions. The cure for high-degree overfitting is not a better optimiser but more data, more regularisation, or a simpler model.

Common mistakes are adding features and judging success on training error, which almost always improves and tells you nothing; fitting the polynomial transformation before splitting the data, which leaks; and choosing the degree by looking at the test set rather than a validation set.

Check yourself: for a degree 3 polynomial model with feature x, what are the three columns that enter the design matrix, and what happens to the number of parameters if there are originally four features? Answer: the columns are x, x squared and x cubed, and each of the four original features gains two extra columns, so the design matrix grows from four columns to twelve, and the parameter count grows from five, including the intercept, to thirteen.

Next we turn to the deeper question of how to tell underfitting from overfitting, which is the subject of the advanced regression section.
LESSON,
        ],
        [
            'title' => 'Self-Check: Multi-Feature Regression, Scaling and Features',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to solve unseen problems on vectorised updates, feature scaling and feature engineering, and identify which of these three areas still needs practice.

This quiz covers multi-feature regression, gradient descent at scale, scaling and feature engineering. Question 1: in matrix form, what single expression produces all m predictions for a multi-feature model? Answer: X @ w + b, where X is the m by n design matrix, w is the n by 1 weight vector and b is the scalar intercept. Question 2: what single expression produces the full gradient vector for the weights? Answer: X.T @ (predictions - y) divided by m, which computes the average error times each feature in one operation. Question 3: why does vectorisation matter? Answer: it replaces Python loops with compiled matrix operations, so the code runs far faster and stays readable, while producing the same values to floating point precision.

Question 4: what is the danger of computing the mean and standard deviation before splitting the data? Answer: the test rows influence the statistics used to transform the training rows, which leaks information from the test set and makes your final error estimate optimistically biased. Question 5: why do unscaled features slow gradient descent down? Answer: they stretch the cost contours into long narrow ellipses, so each step must zigzag across the narrow direction, wasting most of the step's progress. Question 6: which standardisation formula is used in this course, and what does it produce? Answer: subtract the mean and divide by the standard deviation, producing features centred near zero with unit spread.

Question 7: what is the standard procedure for choosing a learning rate? Answer: try several orders of magnitude, typically 0.0001, 0.001, 0.01, 0.1 and 1, plot the cost against iteration for each, and pick the largest value whose cost decreases smoothly without oscillating. Question 8: at what point in the workflow should the split happen? Answer: before any fitting, preprocessing or feature construction that uses data statistics.

Here is a worked example for questions 9 and 10. The training set of square footage values is 1000, 2000 and 3000. Question 9: what is the training mean and the population standard deviation? Answer: the mean is 2000, the squared deviations are 1000000, 0 and 1000000, the variance is 666666.7, and the standard deviation is approximately 816.5. Question 10: what is the normalised value of a 2500 square foot house? Answer: 500 divided by 816.5, which is approximately 0.6124.

Question 11: why can you still use gradient descent after adding polynomial features? Answer: because the model remains linear in its parameters, so the cost function is still a convex quadratic in those parameters and the same update rule applies. Question 12: what happens to the fit as the polynomial degree rises from 2 to 10? Answer: training error falls, often toward zero, but the fitted curve develops oscillations between training points and generalises worse, so validation error rises. Question 13: what is the main symptom that a linear model is underfitting? Answer: residuals that change sign systematically across the range of the feature, for example positive in the middle and negative at both ends.

Common mistakes in this material are trusting training error after adding features, splitting after scaling, and using the test set to choose the polynomial degree.

For practice, load a housing data set with at least four numeric features, split it, standardise the features using training statistics only, fit a linear model with gradient descent using alpha 0.01, and then add squared and cubed versions of the size feature. Compare validation root mean squared error for the linear and cubic models and write one sentence on which you would deploy and why.

Check yourself: why must the mean and standard deviation computed on the training set be reused unchanged for validation and test rows? Answer: because they are part of the fitted model, just like the weights, so reusing them keeps every row on the same scale and avoids leaking test information through the preprocessing statistics.

In the next section we move from regression to classification and build the logistic regression model, where the output becomes a probability rather than a number.
LESSON,
        ],
    ],
];
