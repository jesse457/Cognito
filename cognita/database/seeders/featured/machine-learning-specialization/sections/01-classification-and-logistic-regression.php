<?php

declare(strict_types=1);

return [
    'title' => 'Classification and Logistic Regression',
    'description' => 'This section covers binary classification, the sigmoid hypothesis, decision boundaries, the logistic loss function, gradient descent for classification, and the regularisation that controls overfitting.',
    'lessons' => [
        [
            'title' => 'From Regression to Classification: Setting Up the Problem',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to state why linear regression is the wrong tool for binary labels, describe the supervised classification setup in terms of features and binary labels, and compute the accuracy of a classifier on a small labelled set.

Classification predicts a discrete category rather than a continuous quantity. The labels might be pass or fail, fraud or legitimate, spam or not spam. In the binary case the label set is zero and one, and the model outputs a probability for each class rather than a number. The student data set used in this course is the natural example: features are exam score out of 100, hours studied and whether the student came from a rural or urban school, and the label is whether the student passed, with one meaning pass.

The critical insight is that a linear regression model is not merely suboptimal for classification, it is mathematically invalid. If you fit a line to labels that are only zero and one, the fitted line can take values below zero or above one, which are impossible probabilities. Worse, the squared error cost punishes confident correct predictions harshly: if the true label is 1 and the model predicts 0.9, the squared error is 0.01, but if the true label is 1 and the model predicts 0.01, the squared error is almost 1. The cost therefore pushes the model toward predicting the base rate for everything, which throws away the information in the features. The correct loss respects the fact that predicting 0.99 when the label is 1 is far more valuable than predicting 0.51, and that the cost of overconfidence grows without bound.

There is a second reason to avoid squared error for classification, which is about training dynamics. Squared error makes the gradient of the prediction error proportional to the error itself, so when the prediction is far from the label the gradient is large, which is helpful. Logistic loss behaves differently: as the prediction approaches the wrong answer with confidence, the gradient shrinks, so the optimiser takes smaller and smaller corrective steps exactly when the model is most wrong. This is the well-known problem of gradient saturation, and it is one reason neural networks use other activation functions.

Here is the evaluation side with real numbers. Suppose you have a validation set of ten students, five of whom pass and five of whom fail. A trivial classifier that always predicts pass scores five correct, giving an accuracy of 0.5. Now consider a classifier with a threshold that predicts pass when the exam score is at least 60. On a set where the true results are pass, pass, fail, fail, pass, fail, pass, fail, pass and fail, it gets seven of the ten right, an accuracy of 0.7. Now flip the threshold to 70. On the same set it gets five right, an accuracy of 0.5, because it now predicts fail for two students who actually passed.

Accuracy alone is misleading when classes are imbalanced. If only one percent of transactions are fraudulent, predicting never-fraud gives 99 percent accuracy and is completely useless. This is why the later sections introduce precision, recall and the F1 score, and why the error metrics lesson in the advanced course treats skewed data sets explicitly.

Common mistakes are applying linear regression to binary labels, judging a classifier by accuracy alone on an imbalanced problem, and evaluating on the training set where the model has memorised the labels.

Check yourself: a fraud data set has 1000 transactions of which 10 are fraudulent. A model predicts fraud for none of them. What is its accuracy, and is it a useful model? Answer: the accuracy is 990 out of 1000, which is 99 percent, but the model has no value whatsoever because it catches zero fraud, which is why recall on the fraud class is the metric that matters here.

Next we build the hypothesis that makes classification with a linear model possible, using the sigmoid function.
LESSON,
        ],
        [
            'title' => 'The Sigmoid Function and the Decision Boundary',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to compute the sigmoid function for any real number, explain why it is the natural output function for binary classification, and draw the decision boundary of a fitted logistic regression model.

Logistic regression keeps the linear form of the hypothesis but passes it through a squashing function. The hypothesis is g of z equals 1 over 1 plus e to the negative z, where z equals w transpose times x plus b. The sigmoid maps any real number to a value strictly between zero and one, is increasing, has the symmetry g of minus z equals 1 minus g of z, and satisfies g of zero equals 0.5. Its derivative is g times one minus g, which peaks at 0.25 when z is zero and falls to zero as the absolute value of z grows, a fact that explains both the saturation problem and the vanishing gradient that motivates the ReLU function later.

The interpretation is probabilistic. The sigmoid output is the model's estimate of the probability that the label is one, given the features. To turn that probability into a decision you choose a threshold, most often 0.5, and classify as one when the output exceeds it. Because the thresholding happens on the linear part, the boundary in feature space is the straight line w transpose times x plus b equals zero. That line is the decision boundary of a logistic regression model, and in two features it is a line, in three features a plane, and in higher dimensions a hyperplane.

Here is the arithmetic. Take z equals 2. The exponent of minus 2 is approximately 0.1353, so g is 1 over 1.1353, which is approximately 0.881. Take z equals minus 2 and g is approximately 0.119. Take z equals zero and g is exactly 0.5. Take z equals 5 and g is approximately 0.9933, and take z equals minus 5 and g is approximately 0.0067. The symmetry is exact: 0.881 plus 0.119 equals 1.

Now a complete example with two features. Suppose the fitted parameters are w equals minus 4 and plus 2, and b equals 5. The model predicts pass when the sigmoid of minus 4 times exam score plus 2 times hours studied plus 5 exceeds 0.5, which happens exactly when the argument of the sigmoid exceeds zero. For a student with an exam score of 60 and 4 hours studied, z is minus 240 plus 8 plus 5, which is minus 227, so the sigmoid is effectively zero and the student is predicted to fail. For a student with an exam score of 70 and 5 hours studied, z is minus 280 plus 10 plus 5, which is minus 265, so again the prediction is fail.

Solve for the boundary instead. Setting minus 4 times score plus 2 times hours plus 5 equal to zero gives 2 times hours equal to 4 times score minus 5, so hours equals 2 times score minus 2.5. For a score of 70 the boundary sits at 137.5 hours, which is absurd. The lesson is that boundary geometry is only meaningful once the weights are trained, and the weights are found by minimising a cost, which is the subject of the next lesson.

Common mistakes are interpreting the sigmoid output as a hard label, forgetting that the decision threshold need not be 0.5 when the costs of the two error types differ, and assuming the decision boundary is curved because the sigmoid is curved. The sigmoid is applied to a linear function, so the boundary is always linear in the original features.

Check yourself: with the same parameters w equals minus 4 and plus 2 and b equals 5, what is the predicted class for a student with an exam score of 85 and 8 hours studied, and what is the decision boundary equation? Answer: z is minus 340 plus 16 plus 5, which is minus 319, so the sigmoid is approximately zero and the student is predicted to fail; the boundary is minus 4 times score plus 2 times hours plus 5 equal to zero, which rearranges to hours equals 2 times score minus 2.5.

Next we define the cost function that actually trains this model, and work out its gradient.
LESSON,
        ],
        [
            'title' => 'Logistic Loss, Gradient Descent and Regularisation',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the logistic loss function and the combined cost J, compute the loss for a labelled example by hand, derive the gradient update, and explain what regularisation does and how the lambda term is implemented.

Classification uses a loss that punishes confident mistakes without bound. For one example with label y and predicted probability p, the loss is minus y times the log of p minus one minus y times the log of one minus p. When y equals 1 this reduces to minus the log of p, so a correct confident prediction of 0.99 costs about 0.01 while a wrong confident prediction of 0.01 costs about 4.6. When y equals 0 it reduces to minus the log of one minus p. The total cost J is the average of these losses over the training set, plus a regularisation penalty.

The gradient turns out to be pleasantly clean. Differentiating, the update for each weight is w_j := w_j minus alpha times the average over examples of the quantity p_i minus y_i times x_ij, and the update for the intercept is b := b minus alpha times the average of p_i minus y_i. This is exactly the same form as linear regression with the residual replaced by p minus y, which is why the same code shape works for both.

Here is a worked example. Take one example with a single feature x equals 2, label y equals 1, and current parameters w equals 0.5 and b equals 0. The prediction is z equals 0.5 times 2 plus 0, which is 1, and p equals the sigmoid of 1, which is approximately 0.7311. The loss for this example is minus the log of 0.7311, which is approximately 0.3133. The error term p minus y is 0.7311 minus 1, which is minus 0.2689. With alpha equals 0.1, the update to w is 0.5 minus 0.1 times minus 0.2689 times 2, which is 0.5 plus 0.0538, giving 0.5538. The update to b is 0 minus 0.1 times minus 0.2689, giving 0.0269.

Now take a second example with x equals minus 1 and label y equals 0. With the updated parameters, z is 0.5538 times minus 1 plus 0.0269, which is minus 0.5269, and p is the sigmoid of minus 0.5269, which is approximately 0.3713. The loss is minus the log of one minus 0.3713, which is approximately 0.4634. The error term is 0.3713, which is positive, and because the feature is negative the update pushes w downward. With alpha equals 0.1, the update to w is 0.5538 minus 0.1 times 0.3713 times minus 1, which is 0.5538 plus 0.0371, giving 0.5909.

Now regularisation. The regularised cost adds a penalty of lambda divided by 2m times the sum of the squares of all the weights, deliberately excluding the intercept because shifting the intercept shifts every prediction uniformly and should not be penalised. The gradient therefore becomes p minus y times x plus lambda over m times w for the weights, and the intercept update is unchanged. A larger lambda shrinks the weights toward zero, which for a linear model means a simpler boundary, lower variance and slightly higher bias.

Common mistakes are including b in the penalty, using the sigmoid output as the label when computing the loss, and choosing lambda by looking at the test set. A classic mistake is adding a large lambda when the problem is underfitting, which makes things worse.

Check yourself: with a single example x equals 3, y equals 1, w equals 1, b equals 0 and alpha equals 0.1, what is the new value of w after one update? Answer: z equals 3, p is the sigmoid of 3, which is approximately 0.9526, the error is minus 0.0474, and the update is 1 minus 0.1 times minus 0.0474 times 3, which is 1 plus 0.0142, giving approximately 1.0142.

Next we build the multilayer perceptron, where the same forward propagation idea is chained across layers to model non-linear relationships.
LESSON,
        ],
        [
            'title' => 'Self-Check: Classification and Logistic Regression',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to solve unseen problems on binary classification, the sigmoid function, decision boundaries and logistic loss, and identify the concept that still needs work before you meet neural networks.

This quiz covers classification setup, the sigmoid hypothesis, decision boundaries and the logistic loss. Question 1: why is linear regression mathematically unsuitable for binary labels? Answer: because the fitted line can fall outside the zero to one range, and the squared error cost over-penalises confident correct predictions and pushes the model toward predicting the base rate, discarding the information in the features. Question 2: what does the output of a logistic regression model represent? Answer: the estimated probability that the label is one, given the features. Question 3: what is the range of the sigmoid function? Answer: strictly between zero and one for any finite input, with g of zero equal to 0.5.

Question 4: what is the derivative of the sigmoid, and why does it matter? Answer: it is g times one minus g, which is at most 0.25 and approaches zero for large absolute inputs, so gradients vanish for confident predictions and training slows to a crawl exactly when the model is wrong. Question 5: what is the decision boundary of a logistic regression model with two features? Answer: the straight line where w transpose times x plus b equals zero, obtained by thresholding the sigmoid at 0.5, and it is linear regardless of the curvature of the sigmoid itself.

Question 6: a fraud data set has 1000 transactions with 10 frauds. A model predicts fraud for none. What is its accuracy and its recall on the fraud class? Answer: the accuracy is 99 percent but the recall is zero, because no fraud was detected, which is why accuracy is inadequate for skewed data. Question 7: what does the loss for a single example look like when y equals 1? Answer: minus the log of p, so a prediction of 0.99 costs about 0.01 and a prediction of 0.01 costs about 4.6.

Question 8: why is the intercept usually excluded from the regularisation penalty? Answer: because the intercept shifts every prediction uniformly and carries no extra model complexity, so penalising it would bias the fit without simplifying the decision boundary.

Here is a worked example for questions 9 and 10. The model has w equals minus 4 and plus 2 with b equals 5, predicting pass when the sigmoid output exceeds 0.5. Question 9: what is the predicted class for a student with exam score 90 and 12 hours studied? Answer: z is minus 360 plus 24 plus 5, which is minus 331, so the sigmoid is effectively zero and the student is predicted to fail. Question 10: what is the boundary equation, rewritten in terms of hours as a function of score? Answer: minus 4 times score plus 2 times hours plus 5 equals zero, which gives hours equals 2 times score minus 2.5.

Question 11: one training example has x equals 2, y equals 1, w equals 0.5 and b equals 0. What is p and what is the loss? Answer: z equals 1, p is the sigmoid of 1 at approximately 0.7311, and the loss is minus the log of 0.7311 at approximately 0.3133. Question 12: what happens to the weight update when the feature x is negative and the model over-predicts? Answer: the term p minus y is positive and multiplying by a negative x makes the gradient negative, so the update increases w, pushing the prediction down for that example.

Common mistakes are using the sigmoid as the label, confusing the threshold with the boundary, and believing that a larger lambda always helps because it always reduces training error.

For practice, implement logistic regression from scratch with NumPy, compute the sigmoid, the average loss and the gradient updates for w and b, and compare your training-set loss against scikit-learn's LogisticRegression on the same data with a fixed random_state of 42.

Check yourself: why is the logistic gradient update structurally identical to the linear regression update? Answer: because in both cases the gradient is the average over training examples of the error term times the feature, and the only difference is that the error term is p minus y for classification rather than the raw residual, since the sigmoid transforms the linear output into a probability.

In the next section we chain these forward passes into layers, creating the multilayer perceptron that can model non-linear boundaries.
LESSON,
        ],
    ],
];
