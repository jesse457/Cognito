<?php

declare(strict_types=1);

return [
    'title' => 'Unsupervised Learning: Clustering and Dimensionality Reduction',
    'description' => 'This section covers the two unsupervised workhorses: k-means for grouping similar records, and principal component analysis for compressing many features into a few informative directions.',
    'lessons' => [
        [
            'title' => 'k-Means Clustering and Its Assumptions',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to run k-means by hand, explain the role of the elbow method, and state the two assumptions the method makes about your data.

K-means groups records into k clusters. It starts by placing k centroids at random, assigns every record to its nearest centroid, moves each centroid to the mean of its assigned records, and repeats until the assignments stop changing.

A worked example with two-dimensional points and k equal to 2: the centroids start at 0, 0 and 10, 10. After the first assignment round the points split into a lower-left group and an upper-right group. The centroids then move to the mean of each group, roughly 2, 1.5 and 8.5, 9. After a few more rounds the assignment stops changing and the clusters are stable.

The method assumes that clusters are roughly spherical, similar in size, and separated by distance, which is why it performs poorly on elongated or nested shapes. The elbow method plots the inertia, the sum of squared distances to the nearest centroid, against k and looks for the bend where adding another cluster no longer helps much.

Common mistakes include choosing k by convenience rather than evidence, and interpreting clusters as if they were labelled classes when they are only groups of similar records.

Practice by running k-means with k equal to 2, 3 and 4 on a small dataset and plotting the inertia values.

Check yourself: what does the inertia measure? It is the total squared distance of every point to its assigned centroid, and the correct answer is that it falls as k rises.

Next, you will cluster data with a method that does not assume round shapes.
LESSON,
        ],
        [
            'title' => 'Hierarchical Clustering and Linkage',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to build a dendrogram, describe the difference between single, complete and average linkage, and explain what a cut of the tree means.

Hierarchical clustering builds a tree of merges. It starts with every record in its own cluster, repeatedly joins the two closest clusters, and records the distance at which each merge happened. Drawing these merge distances produces a dendrogram, and choosing a cut height selects how many clusters to keep.

The linkage rule defines what closest means between two clusters. Single linkage compares every pair and uses the smallest distance, which tends to produce long chains. Complete linkage uses the largest distance, which produces compact, even clusters. Average linkage uses the mean of all distances and is a robust compromise.

A worked example with points A at 1, B at 2, C at 9 and D at 10: the smallest distance is one, so A joins B and C joins D. The next merge depends on the rule. Single linkage then merges the two pairs at a distance of seven, complete linkage at eight, and average linkage at seven and a half.

Common mistakes include reading a dendrogram as if the height axis were meaningful on its own, and cutting the tree without checking cluster quality with another measure.

Practice by computing the linkage distances for five points and drawing the dendrogram by hand.

Check yourself: what does cutting a dendrogram at a chosen height produce? The correct answer is the set of clusters that exist at that distance.

Next, you will compress many features into fewer directions.
LESSON,
        ],
        [
            'title' => 'Principal Component Analysis',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain what a principal component is, compute the first component for a small two-dimensional dataset, and use the explained variance ratio to choose how many components to keep.

Principal component analysis finds the direction in feature space along which the data varies most. That direction is the first principal component. The second component is the direction of greatest variance that is orthogonal to the first, and so on. The components are ordered, so the first two usually capture most of the variation.

A worked example with points that lie roughly along the line from 1, 2 to 9, 8: the first component points in the direction of that line, roughly equal parts in x and y, and the data projected onto it spreads out widely. The second component is perpendicular to it, and the data projected onto it barely varies at all.

The explained variance ratio is the share of total variance carried by each component. If the first component explains 82 percent and the second 11 percent, then keeping two components preserves 93 percent of the information while halving the dimension.

Common mistakes include applying the analysis before standardising features, and interpreting components as original features, since each component is usually a mixture of all of them.

Practice by running the analysis on a dataset with five correlated features and reporting how many components reach ninety percent explained variance.

Check yourself: why are the principal components orthogonal to each other? The correct answer is that each one captures variance that the others do not, so they must not overlap.

Next, you will move to problems where the system learns from rewards instead of labels.
LESSON,
        ],
        [
            'title' => 'Check Yourself: Unsupervised Methods',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to choose between clustering and dimensionality reduction and explain the limits of each.

Check yourself, question one: what does k-means assume about cluster shape? The correct answer is that clusters are roughly spherical and separated by distance.

Check yourself, question two: how is k usually chosen for k-means? The correct answer is with the elbow method, looking for the bend in the inertia curve.

Check yourself, question three: what does single linkage produce that complete linkage does not? The correct answer is chain-like clusters that can stretch across the data.

Check yourself, question four: what does the first principal component represent? The correct answer is the direction of greatest variance in the data.

Check yourself, question five: why standardise the data before the analysis? The correct answer is that unscaled features with large ranges would dominate the variance.

Check yourself, question six: what is a common misuse of clustering results? The correct answer is treating the clusters as meaningful labels without validating them.

Practice by writing a short recommendation of one clustering method and one reduction method for a customer segmentation project.

Next, you will learn how an agent can learn from rewards rather than labels.
LESSON,
        ],
    ],
];
