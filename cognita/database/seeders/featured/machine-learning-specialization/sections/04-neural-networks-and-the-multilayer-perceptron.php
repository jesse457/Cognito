<?php

declare(strict_types=1);

return [
    'title' => 'Neural Networks and the Multilayer Perceptron',
    'description' => 'This section shows how a network of simple units learns non-linear patterns, how gradients are computed for its weights, and how to train it on real data.',
    'lessons' => [
        [
            'title' => 'From Logistic Regression to a Single Neuron',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe a neuron as a weighted sum followed by an activation, and explain why stacking neurons lets a model draw non-linear boundaries.

A logistic regression model computes z equals w dot x plus b and then squashes z with the sigmoid function to produce a probability between zero and one. A neuron does exactly the same thing, and a neural network is a stack of such units: the outputs of one layer become the inputs of the next.

A worked example on the housing data: a neuron with weights of 0.3 for area and 0.0002 for age, and a bias of negative 0.5, takes a house of 1,800 square feet aged 40 and computes z equals 0.3 times 1,800 plus 0.0002 times 40 minus 0.5, which is 539.5. The sigmoid of 539.5 is effectively one, so the network is confident the house is expensive.

Common mistakes include expecting the sigmoid output to be a price rather than a probability, and adding layers without normalising the inputs, which makes the weights hard to train.

Practice by hand-computing the weighted sum for three different houses and describing how the prediction changes when you double the area weight.

Check yourself: what does the sigmoid function do to its input? It maps any real number to a value between zero and one.

Next, you will choose activation functions and run a network forward.
LESSON,
        ],
        [
            'title' => 'Activation Functions and Forward Propagation',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to run a full forward pass through a two-layer network and explain why the activation function is what creates non-linearity.

Forward propagation simply means applying every layer in order: compute the weighted sums for the first layer, apply its activation, pass those values to the next layer, and repeat until the output. If you removed the activation functions and stacked only linear steps, the whole network would collapse into a single linear transformation, so the activation is what gives the model its power.

The standard choices are the sigmoid for binary output, the softmax for multi-class output, and the ReLU function, which returns the input when it is positive and zero otherwise, for hidden layers.

A worked example: a hidden unit with inputs 2 and negative 1, weights 0.5 and 0.8 and a bias of 0.1 computes z equals 0.5 times 2 plus 0.8 times negative 1 plus 0.1, which is 0.3. Applying ReLU keeps 0.3 because it is positive, while the sigmoid of 0.3 is about 0.57.

Common mistakes include using the sigmoid in every hidden layer, which slows training, and applying softmax to a single output where a sigmoid is correct.

Practice by building a network with two inputs, three hidden units and one output, then compute the forward pass for two sample points on paper.

Check yourself: what would happen if every activation were the identity function? The network would be equivalent to one linear model, and the correct answer is that it would lose all non-linear power.

Next, you will compute the gradients that tell the weights which way to move.
LESSON,
        ],
        [
            'title' => 'Backpropagation and Gradient Descent',
            'type' => 'video',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain how the chain rule produces the gradients for a network, and how gradient descent uses them to reduce the cost.

Backpropagation computes how much each weight contributed to the error. It starts at the output layer with the derivative of the cost with respect to the prediction, then works backwards, multiplying by the derivative of each activation at every layer. The chain rule turns a long derivative into a chain of small pieces, which is why the method scales to deep networks.

Gradient descent then updates every weight by subtracting the learning rate times its gradient. The learning rate controls the step size: too small and training crawls, too large and the cost oscillates or diverges.

A worked example: a weight with a gradient of 0.8 and a learning rate of 0.01 becomes 0.8 minus 0.01 times 0.8, which is 0.792. Repeating this for many steps drives the weight downhill until the cost stops improving.

Common mistakes include updating the weights before computing all gradients for the current batch, using a learning rate that is too large, and forgetting to shuffle the training data so the last examples dominate the final batches.

Practice by training a one-neuron model on a small dataset, printing the cost every hundred iterations, and trying learning rates of 0.001, 0.01 and 0.1.

Check yourself: what happens to the cost when the learning rate is far too large? It typically rises instead of falling, and the correct answer is that the steps overshoot the minimum each time.

Next, you will look at model families that learn from examples without gradients.
LESSON,
        ],
        [
            'title' => 'Check Yourself: Neural Network Questions',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to answer the core questions about neural networks and spot the usual misconceptions.

Check yourself, question one: what are the three operations inside a neuron? The correct answer is a weighted sum, a bias and an activation function, applied in that order.

Check yourself, question two: why must input features be scaled before training a network? The correct answer is that features on very different scales make the gradient steps unbalanced, so training converges slowly or poorly.

Check yourself, question three: how many parameters does a layer with n inputs and m outputs have? The correct answer is n times m weights plus m biases.

Check yourself, question four: why is a deep network with the identity activation equivalent to a linear model? The correct answer is that composing linear maps still gives a linear map, so all the non-linearity is lost.

Check yourself, question five: what does the training cost curve look like when the learning rate is far too small? The correct answer is that it decreases but very slowly.

Check yourself, question six: why do we evaluate on a separate test set instead of the training set? The correct answer is that training accuracy only measures how well the model memorised the examples it saw.

Practice by writing one paragraph explaining neural networks to a classmate who has only seen linear regression.

Next, you will meet algorithms that learn from labelled examples without gradients.
LESSON,
        ],
    ],
];
