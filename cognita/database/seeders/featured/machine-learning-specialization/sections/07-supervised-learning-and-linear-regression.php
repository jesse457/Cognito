<?php

declare(strict_types=1);

return [
    'title' => 'Supervised Learning and Linear Regression',
    'description' => 'This section introduces supervised learning through the linear regression model, the mean squared error cost function, and gradient descent, ending with a hand-computed and code-based housing-price model.',
    'lessons' => [
        [
            'title' => 'Supervised Learning and the Linear Regression Model',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to state the formal setup of a supervised learning problem in terms of features, labels and a hypothesis function, write the linear regression hypothesis for one and for several features, and predict a target value for a new example using a fitted model.

Supervised learning always has the same shape. You are given a training set of m examples, where each example consists of a feature vector x with, say, n features, and a label y. The learning algorithm searches over a family of hypotheses and returns the one that best matches the training data, measured by a cost function. In the linear regression model the hypothesis is f with parameters w and b equals w times x plus b, where w is a vector of weights, one per feature, and b is the intercept. The output is a continuous number, which is why this is a regression model rather than a classifier.

The housing data set used throughout the first course illustrates this concretely. Each row describes one house with features such as size in square feet, number of bedrooms, number of bathrooms and age in years, and the label is the sale price in dollars. A one-feature model predicts price from size alone using f equals w times size plus b. A multi-feature model predicts price as a weighted sum of all four features plus b. Adding features gives the model more ways to explain variation, but also more ways to overfit, which is the central tension of the whole course.

Here is the multi-feature model stated out. If size is 2100 square feet, bedrooms is 3, bathrooms is 2 and age is 20 years, and the fitted parameters are 120 dollars per square foot, 10000 dollars per bedroom, 15000 dollars per bathroom, minus 1500 dollars per year of age, with an intercept of 50000, then the prediction is 120 times 2100, which is 252000, plus 10000 times 3, which is 30000, plus 15000 times 2, which is 30000, minus 1500 times 20, which is minus 30000, plus 50000. That totals 332000 dollars.

Consider a second house of 1600 square feet with 2 bedrooms, 2 bathrooms and 40 years of age. The same model gives 120 times 1600, which is 192000, plus 10000 times 2, which is 20000, plus 15000 times 2, which is 30000, minus 1500 times 40, which is minus 60000, plus 50000. That totals 232000 dollars. Notice that the age coefficient reduced this prediction by 60000 dollars relative to a brand new house, exactly the behaviour we want from a fitted model, and that both predictions came from one application of the same formula with no special-casing.

The most common misunderstanding is that the weights are chosen by the programmer. They are not. The programmer chooses the hypothesis family and the cost function; the learning procedure chooses w and b. Another mistake is assuming that a larger weight means a more important feature. A weight is measured in units of target per unit of feature, so its magnitude depends on the units of both. Express size in square metres instead of square feet and the weight changes by a factor of about 10.76 without any prediction changing at all.

Check yourself: a model predicts price from square footage using price equals 150 times size plus 20000. For an 1800 square foot house, what is the prediction, and by how much does it change at 2000 square feet? Answer: the prediction is 150 times 1800 plus 20000, which is 290000 dollars, and at 2000 square feet it is 320000 dollars, so the prediction rises by 30000 dollars, exactly 150 times the 200 square foot increase.

In the next lesson we define the cost function that tells us how wrong a candidate set of parameters is, and look at what its shape tells us about the learning problem.
LESSON,
        ],
        [
            'title' => 'The Cost Function J(w, b) and Its Geometry',
            'type' => 'video',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the mean squared error cost function for linear regression from memory, compute it for a small training set by hand, and interpret a contour plot of that function as a landscape that gradient descent will descend.

The cost function for linear regression is written J of w and b equals 1 over 2m times the sum from i equals 1 to m of the quantity f of w, b at x_i minus y_i, all squared. The factor 1 over 2m averages the squared errors across all training examples, and the one half is a convenience that removes a factor of two when you differentiate. The idea behind the squared error is that a bad prediction in either direction should hurt, and that a prediction off by 20 thousand dollars should hurt more than one off by 2 thousand dollars, because the damage grows faster than the gap.

Because the parameters w and b live in a two-dimensional space for a single-feature model, J can be drawn as a surface, and its level sets can be drawn as concentric ellipses. Each ellipse is a set of parameter pairs producing exactly the same cost. The centre is the minimum of J, the parameter pair that minimises the squared error. Gradient descent behaves like a ball rolling downhill: at each step it moves in the direction of steepest descent and converges to the centre. The elliptical shape of the contours is why the path can zigzag when the two parameters sit on very different scales.

Here is the computation by hand. Take three training examples, (1, 2), (2, 3) and (3, 4), so that the data lies exactly on the line y equals x plus 1. Consider the candidate parameters w equals 0 and b equals 0. Then every prediction is 0. The errors are minus 2, minus 3 and minus 4, whose squares are 4, 9 and 16, summing to 29. Since m is 3, J equals 29 divided by 6, which is about 4.83.

Now consider w equals 1 and b equals 1. The predictions are 2, 3 and 4, the errors are 0, 0 and 0, and J equals 0. Now try w equals 1 and b equals 0. The predictions are 1, 2 and 3, the errors are minus 1, minus 1 and minus 1, the squares sum to 3, and J equals 3 divided by 6, which is 0.5. Now try w equals 2 and b equals 0. The predictions are 2, 4 and 6, the errors are 0, 1 and 2, the squares sum to 5, and J equals 5 over 6, which is about 0.83. So of the four candidates, w equals 1 and b equals 1 is best at zero cost, and the ranking of the other three follows the arithmetic exactly.

A useful sanity check when you compute J by hand is to test a deliberately bad value. If you set w and b both to zero and every label is positive, J must be large and positive, never negative. A negative cost almost always means a sign error or a missing square. Another check is that halving m should halve the cost if the examples are duplicated, because the mean is unchanged but the count doubles.

Common mistakes are averaging the errors instead of the squared errors, forgetting the 1 over 2m factor and reporting a sum that grows with data size, and reading the contour plot as if the axes were the data. The axes of the contour plot are the parameters, not the features, so a narrow ellipse means the two parameters are strongly correlated, which is a fact about the data, not about the houses.

Check yourself: for the three points (1, 2), (2, 3) and (3, 4), what is J when w equals 0 and b equals 2? Answer: the predictions are 2, 2 and 2, the errors are 0, minus 1 and minus 2, the squared errors are 0, 1 and 4, they sum to 5, and J equals 5 divided by 6, which is approximately 0.833.

Next we use the geometry of this cost surface to build gradient descent, the algorithm that actually finds the parameters w and b.
LESSON,
        ],
        [
            'title' => 'Gradient Descent, Learning Rate and Convergence',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the gradient descent update rule for linear regression, execute two update steps by hand for a small data set, and diagnose the three classic failure modes of a badly chosen learning rate.

Gradient descent takes the current parameters, computes the gradient of the cost function with respect to them, and moves each parameter against that gradient by an amount controlled by the learning rate alpha. For linear regression the update rule is w := w minus alpha times the average over training examples of the error times the feature, and b := b minus alpha times the average of the errors. The error is the prediction minus the label. A larger alpha means longer strides across the contour plot; alpha is therefore the single most consequential hyperparameter in this model.

Here are two steps by hand on the data set from the previous lesson, with points (1, 2), (2, 3) and (3, 4). Start with w equals 0 and b equals 0, and use alpha equals 0.1. The predictions are 0, 0 and 0. The errors are minus 2, minus 3 and minus 4. The update for b is b := 0 minus 0.1 times the mean of the errors, which is minus 2.5, so b becomes 0.25. The update for w is w := 0 minus 0.1 times the mean of the errors times the features, which is minus 0.1 times the mean of minus 2, minus 6 and minus 12, which is minus 6.67, so w becomes 0.667.

Now step two, with w equals 0.667 and b equals 0.25. The predictions are 0.917, 1.583 and 2.25. The errors are minus 1.083, minus 1.417 and minus 1.75. The new b is 0.25 minus 0.1 times the mean error of minus 1.417, which gives 0.392. The products of error and feature are minus 1.083, minus 2.833 and minus 5.25, with a mean of minus 3.056, so the new w is 0.667 plus 0.306, which is 0.972. Two steps have moved the parameters from a guess of zero and zero to almost the true values of one and one, and the cost has fallen from 4.83 to roughly 0.17.

Three failure modes are worth memorising. If alpha is too large, each step overshoots the minimum and the cost oscillates or diverges, sometimes growing without bound as the parameters fly apart. If alpha is too small, the cost decreases so slowly that training appears frozen and you may stop before converging. A third, subtler failure occurs when the features are on wildly different scales, so the contour plot is a narrow ellipse and the algorithm zigzags across it, wasting most of each step; this is fixed by feature scaling, which is the topic of the next section.

In practice you monitor convergence by plotting the cost against the iteration number and checking that it decreases steadily and flattens out. A good implementation also stops automatically when the improvement per iteration falls below a tiny threshold, and it uses a fixed number of iterations for fair comparison across learning rates. In code the whole update is a handful of lines: compute predictions as a matrix product of X and w plus b, compute the error as predictions minus y, take the mean of the error for the b update and the mean of the error times each column of X for the w update, and subtract alpha times those gradients.

Common mistakes are using the learning rate to fix a badly conditioned problem that feature scaling would have fixed, updating w and b sequentially using already-updated values instead of both gradients from the same iteration, and forgetting that the cost can plateau at a value higher than zero when the model is under-specified.

Check yourself: with the same three points, if alpha is 0.1 and the current parameters are w equals 0.667 and b equals 0.25, what does the very next update to b produce? Answer: the mean error is minus 1.417, so b becomes 0.25 minus 0.1 times minus 1.417, which is 0.392, moving the intercept toward the true value of 1 and reducing the cost.

Next we extend this model to several features at once and address the scaling problem that makes gradient descent behave badly.
LESSON,
        ],
        [
            'title' => 'Self-Check: Linear Regression Fundamentals',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to solve unseen problems on hypotheses, cost functions and gradient descent updates, and pinpoint the weak spot in your understanding before you move to multi-feature models.

This quiz covers the linear regression model, the cost function and the optimisation loop. Question 1: in the hypothesis f of w and b at x equals w times x plus b, what do w and b represent? Answer: w is the vector of weights, one per feature, and b is the intercept, the value predicted when every feature is zero. Question 2: why is the cost function written with a factor of one half in front of the mean squared error? Answer: purely for convenience, because the chain rule then produces a factor of two from the square that cancels cleanly against the two in the derivative.

Question 3: a model predicts price from size using price equals 150 times size plus 20000. What is the prediction for an 1800 square foot house, and what is it for a 2000 square foot house? Answer: 290000 dollars and 320000 dollars respectively. Question 4: why does the value of a weight change if you change the units of its feature? Answer: because the weight measures units of target per unit of feature, so rescaling the feature by a factor c divides the weight by c while leaving predictions unchanged. Question 5: what does a contour plot of J show? Answer: the level sets of the cost function over the parameter space, so each curve is a set of parameter pairs with equal cost, and the centre of the concentric curves is the minimum.

Question 6: what happens to the cost if alpha is set far too large? Answer: the parameter updates overshoot the minimum, so the cost oscillates wildly or grows without bound as the parameters diverge. Question 7: what happens if alpha is far too small? Answer: the cost decreases so slowly that the algorithm appears to make no progress and training is usually stopped before convergence.

Here is a worked example for questions 8 and 9. You have three points, (1, 2), (2, 3) and (3, 4), and you evaluate the candidate parameters w equals 0 and b equals 2. The predictions are 2, 2 and 2, the errors are 0, minus 1 and minus 2, the squared errors are 0, 1 and 4, and the sum is 5. Question 8: what is J? Answer: 5 divided by 2m, where 2m is 6, so J equals approximately 0.833. Question 9: starting from w equals 0 and b equals 0 with alpha equals 0.1, what is the first updated value of b? Answer: the errors are minus 2, minus 3 and minus 4 with mean minus 3, so b becomes 0 minus 0.1 times minus 3, which is 0.3.

Question 10: why is the training error a poor quality metric? Answer: because it measures how well the model memorised the training rows, so an over-parameterised model can score extremely well on it while generalising badly to unseen data. Question 11: a colleague says the largest weight identifies the most important feature. What is wrong with that claim? Answer: weights are not comparable across features because their units differ, so importance must be judged by the effect of the feature on the prediction for a realistic range of that feature, not by the raw coefficient.

Common mistakes in this material are mixing up the roles of parameters and features, forgetting that the cost is a function of the parameters and not of the data, and treating the learning rate as a fixed constant that never needs checking on a new data set.

For practice, implement gradient descent for single-feature linear regression from scratch in Python with NumPy, using a learning rate of 0.1 and 1000 iterations, and print the cost every 200 iterations for three learning rates, 0.001, 0.1 and 1.0, using a data set with a steep but well-conditioned feature.

Check yourself: in one sentence, what does gradient descent actually compute, and what does the learning rate control? Answer: gradient descent repeatedly subtracts a learning-rate-scaled gradient of the cost function from the parameters, moving them toward the minimum of the cost, and the learning rate controls the size of each step along that direction.

In the next section we extend the model to many features, vectorise the computation, and fix the scaling problem that makes naive gradient descent slow.
LESSON,
        ],
    ],
];
