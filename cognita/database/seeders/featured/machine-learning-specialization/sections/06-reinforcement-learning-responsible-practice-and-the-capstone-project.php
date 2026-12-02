<?php

declare(strict_types=1);

return [
    'title' => 'Reinforcement Learning, Responsible Practice and the Capstone Project',
    'description' => 'This final section introduces reinforcement learning, sets the ethical expectations for deployed models, and gives you a complete end-to-end capstone brief.',
    'lessons' => [
        [
            'title' => 'Markov Decision Processes, Rewards and Policies',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe an agent, a state, an action and a reward, and state the assumption that makes a problem a Markov decision process.

In reinforcement learning an agent observes a state, takes an action, receives a reward and moves to a new state. The agent learns a policy, a rule that maps states to actions, that maximises the expected total reward over time.

The Markov property says the current state contains everything needed to predict the next state and reward, so the past does not matter once the state is known. A gridworld where the agent sees only its current cell satisfies this assumption if the walls never move. A warehouse where shelves get rearranged breaks it unless the agent can observe the layout.

A worked example: an agent in a ten by ten grid gets negative one for every step and positive ten on reaching the goal. A policy that always moves right collects about negative nine, while a policy that steps towards the goal in the shortest path collects about negative seven, so the second policy is better.

Common mistakes include rewarding the agent every step, which teaches it to dawdle, and choosing rewards that do not match the real objective.

Practice by writing the state, actions and reward function for a simple recommendation task.

Check yourself: what does the Markov property allow you to ignore? The correct answer is the history of earlier states, because the current state is enough to predict what follows.

Next, you will turn a policy into a table of values and improve it.
LESSON,
        ],
        [
            'title' => 'Q-Learning and the Epsilon-Greedy Policy',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the Q-learning update, explain what the epsilon parameter controls, and describe how an agent explores before it exploits.

Q-learning stores a value for every state and action pair: the expected discounted reward from taking that action and then behaving well afterwards. After each step the agent updates the estimate with the Bellman update, which blends the reward just received with the value of the next state. The discount factor, usually written gamma, controls how much future rewards matter: a gamma of zero means only the immediate reward counts, and a gamma close to one values distant rewards highly.

A worked example: an agent in state s takes action a, receives a reward of 4, and the best next action has a value of 2. With an alpha of 0.5 and a gamma of 0.9 the updated value is the old value plus 0.5 times the bracket of 4 plus 0.9 times 2 minus the old value, so with an old value of 5 the new value is 6.45.

The epsilon-greedy policy chooses the action with the highest value most of the time and a random action with probability epsilon, which keeps the agent exploring. Epsilon is usually decayed over time so the agent settles on the best known action.

Common mistakes include setting epsilon to zero from the start, which freezes the agent on a poor policy, and updating the estimate with the current estimate instead of the target.

Practice by hand-applying one update and one policy choice for a two-state environment.

Check yourself: what does the discount factor control? The correct answer is how much the agent values future rewards relative to immediate ones.

Next, you will turn to the responsibility that comes with putting models in front of people.
LESSON,
        ],
        [
            'title' => 'Fairness, Privacy and Responsible Models',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe three fairness measures, explain why fairness and accuracy can conflict, and list the practical steps for a responsible deployment.

Fairness is not a single definition. Demographic parity asks whether groups receive similar rates of a positive outcome. Equal opportunity asks whether qualified individuals are equally likely to be selected. Equalised odds asks whether the false positive and false negative rates are similar across groups. These measures can be impossible to satisfy at the same time when the base rates differ, which is why the choice must be made explicitly and documented rather than left to chance.

A worked example: a lending model approves 30 percent of applicants in one group and 22 percent in another. If the underlying default rates differ, matching approval rates could still harm the group with the higher default rate, so the team must decide which definition of fairness it is prepared to defend.

Privacy is protected by collecting only what the task needs, limiting who can see individual records, and recording consent and purpose for every dataset. Bias enters through historical outcomes that the model reproduces, through labels collected unevenly across groups, and through features that act as proxies for protected characteristics.

Common mistakes include evaluating only overall accuracy, launching without a monitoring plan, and treating fairness as a one-off check before launch.

Practice by writing a one-page model card covering intended use, data, metrics, fairness checks and monitoring.

Check yourself: why can accuracy and fairness conflict? The correct answer is that the highest accuracy model may achieve its accuracy unevenly across groups.

Next, you will put the whole programme into practice with a capstone project.
LESSON,
        ],
        [
            'title' => 'Capstone Project Brief and Further Study',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to plan, build and present an end-to-end machine learning project, and you will know where to continue afterwards.

The capstone brief has five stages. First, frame a question that a decision maker would actually pay for, such as predicting which subscriptions will lapse next month, and define the prediction target precisely. Second, assemble the data, document its source, define the unit of analysis and split it into training, validation and test sets before any exploratory work touches the test set. Third, prepare the features: clean missing values, encode categories, scale where the model needs it, and keep a record of every transformation. Fourth, train a baseline model, then two or three stronger ones, and compare them on the same metrics with the same splits, always checking the error cases rather than only the headline number. Fifth, present the result, the limitations and the recommendation in a form the decision maker can act on.

A worked example of a capstone: using three years of subscription records, build a churn classifier with logistic regression, random forest and gradient boosting, evaluate precision, recall and the area under the curve, analyse which churners the best model misses, and recommend a retention campaign with an expected value based on the precision of the model.

Check yourself, question one: why split off the test set before exploring the data? The correct answer is that exploring it leaks information and inflates the final score.

Check yourself, question two: what should be reported alongside the headline metric? The correct answer is the behaviour on important subgroups and the types of errors the model makes.

Check yourself, question three: what is the role of the validation set? The correct answer is that it is used to choose models and settings while the test set stays untouched.

Check yourself, question four: what makes a recommendation actionable? The correct answer is that it states what to do, for whom, and what result to expect.

Check yourself, question five: what should the final write-up include besides results? The correct answer is the data description, the method, the evaluation protocol and the limitations.

Practice by writing your capstone proposal in one page: the question, the data, the baseline, the metrics and the deadline.

Further study: continue with the official Machine Learning Specialization at https://www.coursera.org/specializations/machine-learning-introduction and the Stanford listing at https://online.stanford.edu/courses/soe-ymls-machine-learning-specialization, and revisit the DeepLearning.AI specialisation pages for the individual courses on supervised learning, advanced algorithms and unsupervised learning.

That closes the course: take the capstone from proposal to presentation, and keep the model card you wrote as part of your portfolio.
LESSON,
        ],
    ],
];
