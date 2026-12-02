<?php

declare(strict_types=1);

return [
    'title' => 'Orientation: What Machine Learning Is and How This Programme Works',
    'description' => 'This section explains what machine learning is, maps the three constituent courses of the original specialisation, and walks through the end-to-end workflow you will use for every model in the programme.',
    'lessons' => [
        [
            'title' => 'What Machine Learning Is and Where It Fits',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to distinguish supervised, unsupervised and reinforcement learning using concrete examples, explain why a learning algorithm differs from a hand-written rule system, and decide which paradigm fits a given business problem.

A traditional program encodes decisions a programmer already understands. A machine learning algorithm instead receives examples and infers the rule itself, so it generalises to inputs nobody anticipated. In supervised learning each example pairs an input, the feature vector x, with a known label y, and the algorithm adjusts parameters until its predictions match the labels. In unsupervised learning there are no labels; the algorithm searches for structure such as customer segments. In reinforcement learning an agent acts, receives numeric rewards, and learns a policy that maximises long-run reward.

Each paradigm imposes obligations. Supervised learning obliges you to obtain accurate labels, and its ceiling is set by label quality and quantity. Unsupervised learning obliges you to define what a meaningful cluster is. Reinforcement learning obliges you to design a reward function, which is notoriously hard: a badly specified reward produces an agent that games the score rather than doing the task.

Here is a worked example. Take coffee roasting data of 100 batches, each with a temperature and a roasting time, every batch labelled good or badly roasted. Learning a rule from those labels is supervised learning, and the fitted rule resembles good if temperature is at least 200 degrees and time at least 12 minutes. Drop the labels and group batches by roasting profile, and you have unsupervised clustering. Instead let a robot arm control the roast and award plus one for each batch reaching the target profile and minus one for a scorched batch, and you have reinforcement learning, since no table of correct answers exists.

Two mistakes dominate. The first is assuming machine learning needs huge datasets or neural networks, when many production systems use a handful of features, a few hundred rows and a linear model that wins because the data is clean and the problem is simple. The second is treating the algorithm as the project, when most of the work is deciding what the labels mean, what an error costs and how you will know the model beats a trivial baseline.

For practice, write a short Python snippet using scikit-learn that loads a CSV of labelled coffee batches with columns temperature, time and quality, splits it with train_test_split using random_state 42, fits a LogisticRegression model on the training rows, and prints validation accuracy against a majority-class baseline.

Check yourself: a bank wants to group customers into segments automatically with no historical segment labels. Which paradigm applies, and what must the bank supply that a supervised model would not require? Answer: unsupervised learning, because the bank has inputs such as age, income and balance but no target column, so it must supply a definition of what makes a segment interesting and a way to validate the groups. In the next lesson we look at how the programme is structured and what you will build in each of its three courses.
LESSON,
        ],
        [
            'title' => 'How the Specialization Is Structured and What You Will Build',
            'type' => 'video',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe the three courses that make up the Machine Learning Specialization and the topics inside each, state how much time the published programme expects a learner to invest, and explain what a portfolio-ready artefact looks like at the end of each course.

The programme is a collaboration between Stanford Online and DeepLearning.AI, taught by Andrew Ng, and Coursera delivers it as a three-course series totalling 95 hours of content: 33 hours for Course 1, 34 for Course 2 and 28 for Course 3. Coursera advertises a flexible schedule of roughly two months at ten hours a week for the series, and each course page lists three weeks at ten hours a week beside its hour total. The named tools are NumPy, scikit-learn and TensorFlow, and every assignment is written in Python rather than the Octave used in the original 2012 course.

Course 1, currently titled Supervised Machine Learning: Regression and Classification, covers the linear regression model, the cost function, gradient descent, multiple features, vectorisation, feature scaling, feature engineering, polynomial regression, overfitting, regularisation, classification, logistic regression and the decision boundary. Course 2, titled Advanced Learning Algorithms, covers neural networks from neurons to multilayer perceptrons, activation functions, softmax and multiclass classification, the Adam optimiser, bias and variance diagnosis, learning curves, error analysis, decision trees, random forests and boosted trees such as XGBoost. Course 3, titled Unsupervised Learning, Recommenders, Reinforcement Learning, covers clustering, dimensionality reduction, anomaly detection, collaborative filtering and content-based recommender systems, and reinforcement learning.

Here is how a realistic twelve-week plan maps onto that content at ten hours a week. Weeks one and two cover Course 1 regression and the housing data set. Week three covers multi-feature regression, scaling and feature engineering. Weeks four and five cover logistic regression, overfitting and regularisation, ending with a lab that reports training and validation error for several regularisation values. Weeks six and seven start Course 2 with forward propagation in TensorFlow and from-scratch backpropagation. Week eight covers activation functions, softmax and multiclass classification on handwritten digits. Week nine covers the advice on applying machine learning, including how to split data into training, cross-validation and test sets. Week ten covers decision trees and tree ensembles, ending with a graded assignment. Week eleven covers the unsupervised material, clustering and dimensionality reduction. Week twelve covers recommender systems and reinforcement learning, and is where you assemble a capstone notebook that ties a data set, a model and an evaluation story together.

Common mistakes include buying a subscription and consuming only the videos, which produces a feeling of progress without a single trained model, and trying to finish all three courses in a fortnight, which produces half-finished notebooks. A second mistake is starting with the neural network material because it looks impressive, when the practical value of this programme lies in the unglamorous foundations: cost functions, split discipline and error analysis.

For practice, write a one-page study plan with four weekly blocks, each naming the course, the module, the notebook you will complete and the artefact you will keep, and add a fifth block reserved for the capstone write-up.

Check yourself: according to the published course pages, how many hours does Course 2 contain, and which libraries does the programme expect you to use besides TensorFlow? Answer: Course 2 is listed at 34 hours, and the tools named across the programme are NumPy and scikit-learn alongside TensorFlow, with Python as the language for every assignment. Next we follow one data set from raw rows to a decision you could defend to a stakeholder.
LESSON,
        ],
        [
            'title' => 'The ML Workflow: Data, Features, Models and Evaluation',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to lay out the full workflow from problem definition to monitored deployment, compute a baseline error and a model error on a held-out set, and explain why splitting your data before you fit anything is the single most important habit in machine learning.

The workflow has seven stages. You define the question and the prediction target. You collect data and audit it. You split it into training, validation and test portions. You preprocess it, handling missing values, encoding categorical variables and scaling numeric ones. You train a model by minimising a cost function with an optimisation algorithm. You evaluate it against a baseline and against the errors that actually matter. And you deploy it with monitoring, because the world changes and the model will drift.

The cost function expresses how wrong the model is. For a regression model that predicts a continuous number, such as house price from square footage, the usual choice is the mean squared error, written J(w) equals 1 over 2m times the sum of the squared differences between prediction and label. The factor of one half exists so the derivative has a convenient factor of two that cancels. Squaring penalises large errors disproportionately, which is what you want when an error of 200 thousand dollars on a house is far more damaging than an error of 2 thousand dollars.

Here is the workflow applied to 100 student scores, each with hours studied and an exam mark out of 100. You split 60 rows for training, 20 for validation and 20 for testing. The first model you fit is a constant: the mean of the 60 training scores, which is 68. That is your baseline, and any real model must beat it on the 20 validation rows. Suppose those validation marks are 74, 61, 80, 55, 68, 72, 90, 65, 77, 70, 58, 84, 69, 73, 66, 71, 79, 63, 76 and 67.

The gaps around the baseline 68 are 6, minus 7, 12, minus 13 and 0 for the first five rows, whose squares are 36, 49, 144, 169 and 0, summing to 398. Doing the same for all 20 gaps gives 2271, so the mean squared error is 2271 over 20, which is 113.55, and the root mean squared error is the square root of that, about 10.66 marks. Now suppose a linear model trained on the 60 training rows gives a validation mean squared error of 42.5 and a root mean squared error of 6.52 marks. That model has cut the typical error by roughly 39 percent against the baseline, which is the comparison that actually justifies shipping it.

Common mistakes in this stage are severe. Splitting after fitting lets information leak from the test set into the model, so the reported error becomes meaningless. Tuning a thousand hyperparameter variants against the test set turns it into a validation set and destroys your only unbiased estimate. Using training error as your quality metric rewards memorisation, which is why a thousand-feature model can beat a ten-feature model on training error and lose badly in production.

For practice, write a short Python snippet using scikit-learn that loads a CSV of housing prices with two columns, size and price, splits it with train_test_split using random_state 42, fits a LinearRegression model on the training portion, and prints the root mean squared error on both training and validation portions side by side. Then write one sentence explaining which number you would report to a stakeholder and why it is not the larger one.

Check yourself: your baseline predicts 68 for every student and produces a validation root mean squared error of 10.66 marks, while a trained linear model produces 6.52 marks. Is the model useful? Answer: yes, because it improves on the baseline by about 39 percent on data it never saw, but only if the split was made before training and no further tuning occurred against the validation set after that number was recorded. In the next section we begin Course 1 properly with the linear regression model and its cost function.
LESSON,
        ],
        [
            'title' => 'Orientation Self-Check: Concepts, Structure and Workflow',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to score your understanding of the three learning paradigms, the published structure of the specialisation and the modelling workflow, and identify precisely which concept needs more work before you continue.

This quiz recaps the section. A coffee roasting data set of 100 batches has two features, temperature and roasting time, and every batch is labelled good or badly roasted. Question 1: which paradigm does learning a rule from these 100 labelled batches belong to? Answer: supervised learning, because each example pairs features with a known label. Question 2: what is the name for the vector of numbers describing one example? Answer: the feature vector, written x, while the label for that example is written y. Question 3: if you remove the labels and ask a program to group batches by profile, which paradigm is that? Answer: unsupervised learning.

Question 4: what distinguishes reinforcement learning from both of the others? Answer: there is no fixed training set and no per-example label. Instead an agent interacts with an environment, receives numeric rewards, and learns a policy that maximises expected long-run reward. Question 5: a robotics team writes code that rewards an arm for each correctly welded joint. Which paradigm, and what is the hardest design decision? Answer: reinforcement learning, and the hardest decision is specifying the reward function, because a badly shaped reward produces behaviour that games the metric rather than completing the task. Question 6: which three courses make up the specialisation and how many hours do they total? Answer: Supervised Machine Learning: Regression and Classification at 33 hours, Advanced Learning Algorithms at 34 hours, and Unsupervised Learning, Recommenders, Reinforcement Learning at 28 hours, for 95 hours in total, advertised as about two months at ten hours a week.

Here is a worked mini-example for questions 7 and 8. You fit a constant predictor that always outputs 70 on a validation set of five marks: 90, 60, 80, 50 and 100. The gaps are 20, minus 10, 10, minus 20 and 30. Question 7: what is the mean squared error of this baseline? Answer: the squared gaps are 400, 100, 100, 400 and 900, which sum to 1900, and dividing by the 5 validation examples gives 380. Question 8: a trained model produces a mean squared error of 95 on the same five rows. Is it better, and by how much? Answer: yes, it reduces the mean squared error from 380 to 95, a reduction of 285, or 75 percent, so it clearly beats the baseline on unseen data. Question 9: you fit a model, then realise you want to try three values of the regularisation parameter, so you evaluate all three against the test set and report the best. What has gone wrong? Answer: the test set has been used for model selection, so it has effectively become a validation set and your final reported error is optimistically biased.

Common mistakes in this orientation stage are skipping the workflow in favour of jumping straight to code, treating a baseline as optional, and believing that a larger training set alone will fix a poorly chosen target. Another is confusing the three paradigms, which then makes later material on regularisation, clustering and reward design feel unmotivated.

For practice, write a one-page plan for a project that predicts whether a student will pass a course from hours studied, attendance percentage and prior grade. Name the target, the features, the split proportions, the baseline, the cost function you would use and the metric you would report, and state what would make you abandon the project.

Check yourself: in one sentence, what is the single most important habit you should form in this programme? Answer: split your data into training, validation and test sets before you fit anything, use the validation set for all choices, and open the test set exactly once at the end, because every other technique in this course only works if your error estimates are honest. In the next section we build the first supervised model from scratch, deriving its cost function and taking the first gradient descent steps by hand.
LESSON,
        ],
    ],
];
