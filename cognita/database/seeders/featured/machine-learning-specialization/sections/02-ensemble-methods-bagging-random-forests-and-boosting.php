<?php

declare(strict_types=1);

return [
    'title' => '08 Ensemble Methods: Bagging, Random Forests and Boosting',
    'description' => 'This section explains how combining many simple models beats one complex model, covering bootstrap aggregation, random forests and gradient boosting with learning rate and shrinkage. By the end of it you can train and tune an ensemble, explain the bias and variance trade-off each ensemble makes, and pick the right ensemble for a data set.',
    'lessons' => [
        [
            'title' => 'Why Ensembles Work: Variance Reduction Through Bagging',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain how averaging many models reduces prediction variance, implement bootstrap aggregation for a regression task, and judge when averaging will not help a model.

A deep decision tree is a high variance learner: one misplaced split at the root reshapes the whole tree. In the bias and variance decomposition, prediction error equals bias squared plus variance plus irreducible noise. Bagging leaves the base learner's bias unchanged and attacks the variance term, so it helps unstable learners such as unpruned trees far more than stable ones.

Bootstrap aggregation draws B training sets of the original size by sampling with replacement, trains one model on each, then averages predictions for regression or takes a majority vote for classification. The models must differ for this to pay off: with pairwise error correlation r and individual variance s squared, the average has variance r times s squared plus one minus r times s squared over B. The first term survives averaging, and removing it is what random forests add.

Take 25 bagged trees whose error variance is 4.0, so one tree has standard deviation 2.0, with pairwise correlation r of 0.2. The averaged prediction has variance 0.2 times 4.0 plus 0.8 times 4.0 over 25, which is 0.8 plus 0.128 equals 0.928, a standard deviation near 0.96. Fully decorrelated trees would give 4.0 over 25 equals 0.16. Five trees predicting 1.0, 1.4, 0.8, 1.2 and 1.6 for one row average 1.2, closer to a true 1.25 than any tree alone, so bagging buys stability rather than new signal.

Common mistakes include training every tree on the full data set, which yields identical trees and no benefit, and believing that bagging reduces bias. Students also use too few trees, quote training error as evidence of generalisation, and ignore the out-of-bag estimate, even though each resample leaves roughly 37 percent of rows unselected.

Practice task: on a regression set with at least 500 rows, fit one unpruned tree and a 100 tree bagged ensemble with a fixed seed, report root mean squared error for both on a held-out split, then compute the out-of-bag score and compare it with the test error.

Check yourself: for 25 bagged trees with variance 4.0 and pairwise correlation 0.2, what is the variance of the average, and what would it be without correlation? The correct answer is 0.928 and 0.16, since variance falls to 0.2 times 4.0 plus 0.8 times 4.0 over 25.

The next lesson makes that decorrelation explicit with feature randomness and shows how out-of-bag predictions give you a validation estimate for free.
LESSON,
        ],
        [
            'title' => 'Random Forests: Feature Randomness and Out-of-Bag Evaluation',
            'type' => 'video',
            'duration_minutes' => 45,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe how random forests decorrelate trees through feature subsampling, choose how many features to try at each split, and use out-of-bag predictions to estimate error without a separate validation set.

Bootstrap aggregation alone leaves trees correlated, because a strong predictor often looks best at the root of every resample. A random forest fixes this by drawing, at each split, only a random subset of candidate features. For classification with p features the usual choice is the square root of p, and for regression about one third of p. Each tree then explores a different part of feature space, and because their mistakes differ more, averaging cancels more of the error. This trades a little accuracy per tree for a large gain in the ensemble.

There is a second benefit. A bootstrap sample of n rows omits each row with probability of about one over e, which is 0.368, so roughly 36.8 percent of rows are out of bag for any given tree. Predictions from trees that never saw a row form an honest out-of-bag estimate of that row's error. With 100 trees and 1000 rows you get about 36,800 out-of-bag predictions, enough to compare feature sets and hyper-parameters cheaply. The estimate is slightly pessimistic when trees are highly correlated, because the trees that omitted a row are the unusual ones.

Suppose nine features and 100 trees. The square root of nine is three, so every split considers only three features. If one feature is a near perfect predictor of the target, roughly one split in three offers it as a candidate, which stops one dominant feature from dictating every tree's structure. With 200 trees and 1000 rows, each row is held out from roughly 74 trees on average, and you can aggregate those 74 predictions into a single out-of-bag prediction per row.

Common mistakes include leaving the feature limit at its default so the forest behaves like plain bagging, and trusting impurity based feature importance as a causal statement about the data. Students also stop at 10 trees when the error curve is still falling, and they tune the feature limit on the test set rather than on out-of-bag or validation data.

Practice task: build a random forest on the same data set as the previous lesson, sweep the number of features per split over 1, 3, 9 and 18, and record the out-of-bag error for each setting together with training time. Report which value wins and explain the shape of the curve.

Check yourself: with 100 trees and 1000 rows, roughly how many predictions does each row receive from trees that never saw it? The correct answer is about 37, since a row is omitted with probability 0.368 from each tree.

The next lesson switches from parallel trees to sequential trees and shows how boosting attacks bias as well as variance.
LESSON,
        ],
        [
            'title' => 'Gradient Boosting, Learning Rate and Shrinkage',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to implement stagewise gradient boosting with a learning rate, explain what shrinkage does to the bias and variance of the final model, and use a validation set to choose the number of boosting rounds.

Bagging trains trees in parallel and each tree corrects the others. Boosting trains trees in sequence, and each new tree is fitted to the errors of the ensemble built so far. In the squared error case this means fitting a tree to the residual r equals y minus F of x, where F is the current prediction. The update is F new equals F plus learning rate times f, where f is the new tree and the learning rate is a shrinkage factor typically between 0.02 and 0.2. More generally boosting minimises the loss by taking a gradient descent step in function space, where the negative gradient of squared error is the residual and of cross entropy is the difference between the predicted probability and the label.

The learning rate controls how much each tree is allowed to correct. A large rate takes big steps and reaches a good fit in few rounds, but it overfits quickly and is unstable. A small rate takes tiny steps, so the model underfits for a while and needs many rounds, yet generalises better. Shrinkage is the reason boosted trees usually need early stopping: validation error is tracked after every round and the best round is kept.

Work through one row. The initial prediction is the mean of the labels, say 6.0, and the true label is 10.0, so the residual is 4.0. With a learning rate of 0.1 the new tree may predict a correction of 3.5, giving a new prediction of 6.0 plus 0.1 times 3.5 equals 6.35. The residual is now 3.65. A second tree predicting 4.2 moves the prediction to 6.35 plus 0.42 equals 6.77, and the residual falls to 3.23. Twenty rounds of such small corrections are needed to approach the target, which is why hundreds of rounds are normal.

Common mistakes include setting the learning rate too high and training thousands of rounds without validation, which fits the noise. Students also expect boosted trees to beat random forests on small data, where they usually do not, and they forget column and row subsampling, regularisation terms and early stopping, all of which libraries such as XGBoost and LightGBM apply by default.

Practice task: implement boosting by hand on 1000 training rows, fitting a shallow tree to residuals after each round, with a learning rate of 0.1 and up to 300 rounds. Track validation root mean squared error after every round, plot it, and report the best round and the score at round 300.

Check yourself: with an initial prediction of 6.0, a true label of 10.0 and a learning rate of 0.1, what does the residual become after a tree predicting a correction of 3.5? The correct answer is 3.65, because the prediction moves to 6.35 and the residual becomes 10.0 minus 6.35.

The next lesson turns to the learning problems that ensembles do not solve on their own.
LESSON,
        ],
        [
            'title' => 'Check Your Understanding: Ensembles',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to choose between bagging, random forests and boosting for a given data set, compute ensemble variance from correlation, and set the main hyper-parameters of each method without guessing.

Ensembles control variance by making many differently wrong models. Bagging averages models trained on resampled data, random forests add feature randomness to decorrelate the trees further, and boosting fits trees sequentially to the errors of the ensemble so that each tree reduces bias as well as variance. The learning rate in boosting is a shrinkage factor that trades speed of fitting against overfitting risk, which is why boosted trees need early stopping.

Worked check. Twenty trees each have error variance 2.5 and pairwise correlation 0.1, so the variance of their average is 0.1 times 2.5 plus 0.9 times 2.5 over 20, which is 0.25 plus 0.1125 equals 0.3625, a standard deviation near 0.60 against 1.58 for a single tree.

Common mistakes to avoid are choosing boosting first on a data set with a few hundred rows, tuning on the test set, reporting training error, assuming more trees can repair a badly chosen feature set, and forgetting that feature scaling does not matter for trees but does matter for the models you compare against them.

Practice task: for a classification data set of your choice, fit a single decision tree, a 100 tree random forest and a boosted model with early stopping. Report validation accuracy, training time and the number of features used at each split for the forest, then write three sentences justifying which model you would ship.

Check yourself: does bagging reduce bias, variance or both? The correct answer is that bagging mainly reduces variance while leaving bias roughly unchanged, because averaging predictions of models with the same inductive bias cannot remove a systematic error, whereas boosting explicitly fits residuals and therefore reduces bias as well.

First self-check question: what fraction of rows is out of bag for a given tree in a bootstrap sample? The answer is about 36.8 percent. Second self-check question: how many features should a classification split try when there are 16 features? The answer is about the square root of 16, which is 4. Third self-check question: why must the trees in a bagging ensemble differ? The answer is that perfectly correlated trees produce an average with the same variance as one tree.

Fourth self-check question: what does a learning rate of 0.05 do to the number of rounds needed? The answer is that each round corrects only five percent of the current error, so many more rounds are required. Fifth self-check question: which is the honest way to compare a boosted model across settings? The answer is to fix a validation set, evaluate after every round, keep the best round, then confirm once on the test set. Sixth self-check question: when is a neural network a better choice than a tree ensemble? The answer is when the data is very large and highly structured, such as images or text, where learned feature representations beat hand engineered splits.

That closes the ensemble section, and the next section moves to the opposite problem, finding structure in data that has no labels at all.
LESSON,
        ],
    ],
];
