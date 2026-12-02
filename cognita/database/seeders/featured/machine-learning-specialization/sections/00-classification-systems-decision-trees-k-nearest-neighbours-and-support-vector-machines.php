<?php

declare(strict_types=1);

return [
    'title' => 'Classification Systems: Decision Trees, k-Nearest Neighbours and Support Vector Machines',
    'description' => 'This section compares three classification families that learn from labelled examples in different ways: trees split the space, nearest neighbours memorise it, and support vector machines find the widest separating margin.',
    'lessons' => [
        [
            'title' => 'Decision Trees and How a Split Is Chosen',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to build a decision tree for a classification problem and explain how information gain decides which split to make.

A decision tree asks a sequence of yes-or-no questions about the features. At each node the algorithm picks the feature and threshold that produce the purest groups of labels. The standard measure is information gain: the reduction in entropy, which is the uncertainty measured in bits, obtained by making the split.

A worked example with exam marks and study hours: a group of ten students with three passes and seven fails has an entropy of about 0.88 bits. Splitting on whether study hours exceed five produces a pure group of five passes and a group of five students with three passes and two fails, so the weighted entropy after the split is about 0.48 bits and the information gain is about 0.40 bits. That split is chosen because it gains the most.

Common mistakes include letting a tree grow until every leaf holds a single example, which memorises the training set, and ignoring the cost of a false positive in a medical or safety setting.

Practice by hand-building a tree with two features and six labelled examples, then compute the entropy before and after each candidate split.

Check yourself: what does a leaf that contains a single class mean? It means every training example that reached that leaf was labelled the same way, and the correct answer is that the subtree predicts that class.

Next, you will meet a method that simply memorises the training set.
LESSON,
        ],
        [
            'title' => 'k-Nearest Neighbours and Distance Metrics',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to classify a new point with k-nearest neighbours, and explain how the choice of k and of the distance metric changes the result.

K-nearest neighbours stores every training example and classifies a new point by looking at its k closest neighbours in feature space, then taking the majority label. There is no training phase, which makes it a good baseline to check other models against.

The distance metric defines what nearby means. Euclidean distance measures straight-line distance and is sensitive to the scale of each feature, so features must be normalised first. Manhattan distance sums the absolute differences and is less sensitive to outliers.

A worked example with k equal to 3: a new customer is nearest to two churned customers and one retained customer, so the model predicts churn. With k equal to 1 the prediction would flip to retained, because a single very close neighbour decides the answer.

Common mistakes include choosing a very small k, which makes the model noisy, and forgetting to scale features, so the feature with the largest range dominates the distance.

Practice by classifying ten points with k equal to 1 and k equal to 5 and recording how many predictions change.

Check yourself: why is k-nearest neighbours slow at prediction time? Because it compares the new point against the whole training set, and the correct answer is that the cost is paid at prediction rather than at training.

Next, you will learn the model that looks for the widest possible margin.
LESSON,
        ],
        [
            'title' => 'Support Vector Machines and the Margin',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain the margin of a support vector machine, describe the role of the support vectors, and say when a kernel changes the picture.

A support vector machine looks for the hyperplane that separates the two classes with the largest possible margin. The margin is the distance between the hyperplane and the nearest training point on each side. Only the points closest to the boundary matter, and those points are the support vectors; if you deleted every other point, the boundary would stay the same.

The margin is controlled by a parameter usually written C. A small C allows some misclassified points in exchange for a wider, smoother margin. A large C insists on classifying every training point correctly, which often means a wiggly boundary that overfits.

A worked example: two points at coordinates 1, 1 and 3, 3 in one class and 2, 2 and 4, 4 in the other cannot be separated by a straight line. A kernel such as the radial basis function maps each point into a higher-dimensional space where a straight boundary becomes possible, and the projection back to the original space is a curve.

Common mistakes include scaling the features before training, and assuming a linear kernel is always sufficient.

Practice by drawing a linear boundary for two well-separated clusters, then drawing it again with an outlier added and watch the margin shrink.

Check yourself: which points determine the position of the boundary? The correct answer is the support vectors, the points closest to the margin on each side.

Next, you will turn to problems where there are no labels at all.
LESSON,
        ],
        [
            'title' => 'Check Yourself: Classification Systems',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to compare the three classification families and choose an appropriate one for a given problem.

Check yourself, question one: why does a deep decision tree overfit? The correct answer is that it keeps splitting until each leaf is pure, so it memorises the training noise.

Check yourself, question two: what is the main practical downside of k-nearest neighbours? The correct answer is that prediction cost grows with the size of the training set.

Check yourself, question three: what do support vectors represent? The correct answer is the training points closest to the separating boundary, which alone define it.

Check yourself, question four: how does the parameter C affect a support vector machine? The correct answer is that a larger C penalises misclassification more heavily and narrows the margin.

Check yourself, question five: which of the three methods needs feature scaling? The correct answer is all of them, because each relies on distances or splits across feature ranges.

Check yourself, question six: which method would you start with on a new dataset as a baseline? The correct answer is k-nearest neighbours, because it needs no tuning and trains instantly.

Practice by writing three sentences comparing the three methods for a colleague who must pick one for a spam filter.

Next, you will learn what to do when the data has no labels at all.
LESSON,
        ],
    ],
];
