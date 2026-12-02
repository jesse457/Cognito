<?php

declare(strict_types=1);

return [
    'title' => 'Week 0 Scratch: Conditionals, Loops, Sensing and Puzzles',
    'description' => 'This section develops Scratch’s Boolean expressions, conditionals, loops, and sensing blocks through interactive puzzles. Learners create responsive behavior, track score and state, and debug a small game.',
    'lessons' => [
        [
            'title' => 'Boolean Expressions and Conditionals',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to construct Boolean expressions in Scratch, use if and else to select behavior, and design mutually exclusive conditions that cover every relevant case.

A Boolean expression evaluates to either true or false. Scratch provides hexagonal blocks for comparisons and logic. Equality uses a blank input that can hold a number, text, or a reporter. Less than, greater than, and equal to compare two numeric values. The blocks “and,” “or,” and “not” combine other Boolean expressions. Sensors also produce Boolean values, such as whether a key is pressed, whether a sprite touches another, or whether the mouse is down.

An “if” block runs its contained blocks only when its condition is true. An “if else” block chooses between two paths. The structure of the condition should make mutually exclusive outcomes obvious. If a score is at least 10, the game could announce victory; otherwise it asks whether the score is positive and gives a smaller reward; otherwise it reports no score. The final else covers every remaining case without redundantly checking equality after two strict inequalities.

Consider a sprite that should point toward the mouse only when the pointer is to its right. The expression x position of mouse greater than x position of sprite is true in that case. Combining it with the opposite comparison using “or” allows one movement script to handle both directions. Adding “and” can require a vertical condition as well, producing movement only when the mouse lies diagonally in a selected quadrant.

Common mistakes include writing a condition with no inputs, comparing a rounded display value instead of the underlying value, and nesting unrelated conditions until the logic is unclear. Another mistake is assuming that an if block waits while its condition remains true; it evaluates once unless placed inside a loop. Keep conditionals close to the state they inspect, name important variables clearly, and test equality, less-than, and greater-than boundaries.

Practice by writing a temperature advice script. If the temperature is below 0, say “Freezing.” Otherwise, if it is below 20, say “Cool.” Otherwise, say “Warm.” Test values negative 1, 0, 19, and 20, and explain which boundary belongs to which branch.

Check yourself: Why should a final else often be used after tests for “less than” and “greater than”? The correct answer is that it handles the remaining equal case and guarantees that one branch always runs.

Next, use repetition to express algorithms efficiently without copying the same blocks many times.
LESSON,
        ],
        [
            'title' => 'Loops and Repetition',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to use repeat, repeat until, forever, and for-each loops in Scratch, and you will be able to choose a loop whose termination condition matches the problem.

A loop runs a body of blocks multiple times. Scratch’s “repeat n” block runs exactly n times. “Repeat until” runs its body before checking whether the condition is true, so it always executes at least once. “Forever” repeats until another script or the user stops it. A “for each” block applies a body to every item in a list.

A fixed count is best expressed with “repeat.” Drawing four squares can use repeat 4 with blocks that move 20 steps and turn 90 degrees. A countdown can use repeat 10 while decreasing a variable from 10 to 1. The important design point is that the body describes what happens once; the loop describes how many times it happens.

For indefinite behavior, a condition-driven loop is clearer. A game might say “repeat until touching goal,” then increase score and broadcast a win event. A sprite might use “forever” to respond to keyboard input. Such a loop must include a wait or another yielding action; otherwise it can prevent other scripts from responding. In Scratch, “wait 0 seconds” yields briefly, and movement scripts commonly alternate work with waits.

“Repeat until” differs subtly from “forever if.” To collect ten coins, a script can repeat until score equals 10, checking whether a coin was collected during each iteration. The loop ends after the iteration that makes the condition true. A condition that can never become true produces an endless loop, so every repeat-until program needs a reachable exit state.

Common mistakes include using forever when the count is known, decrementing the wrong counter, and putting a changing condition inside the body when it belongs in the loop’s test. Another common issue is relying on exact equality with a floating or accumulating value. If exact equality is fragile, count successful events directly rather than testing a computed total.

Practice by writing a loop that animates a walking sprite through four costumes and then switches to a “stopped” costume. Use repeat 4 for the walk and ensure the final costume is shown after the loop. Then change it to repeat until a game variable says “tired.”

Check yourself: What is one behavioral difference between “repeat until” and “forever”? The correct answer is that “repeat until” can terminate when its condition becomes true and always executes its body at least once, whereas “forever” has no built-in exit condition.

Next, connect loops and conditionals to sensing blocks so a program can react to keys, collisions, colors, sound, time, and the mouse.
LESSON,
        ],
        [
            'title' => 'Sensing, Game State and Scratch Puzzles',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to use Scratch’s sensing blocks to detect keyboard input, sprite collisions, color contact, elapsed time, and mouse position, and you will be able to implement the mechanics of a small interactive puzzle.

Sensing blocks fall into several groups. Keyboard sensing reports whether a named key is pressed. Collision sensing reports whether one sprite touches another or touches a stage edge. Color sensing tests whether a sprite’s color overlaps a color at a point on the stage. The timer measures seconds since the project began or since the timer was reset. Mouse reporters provide pointer position, whether the mouse is down, and the location of clicks. These values become inputs to comparisons and therefore to conditionals.

CS50’s lecture develops puzzles by decomposition. In “Oscartime,” the goal is to catch falling rubbish before it reaches the character. One sprite moves downward by changing y by negative 1 inside a forever loop. Another detects the collision and resets the rubbish to a random x coordinate near the top. Score state can be stored in a variable and increased on each catch. The solution emerges from separate scripts for movement, collision, and scoring.

In “Ivy’s Hardest Game,” a character responds to arrow keys. A custom block named “listen for keyboard” checks each arrow key and changes x or y accordingly. A custom block named “feel for walls” detects the left or right edge and moves the sprite inward. These blocks are functions: they name behavior and hide repeated mechanics. The sprite begins with a green-flag script that places it at the center and starts the relevant loops.

A common puzzle bug is using a key-pressed event for movement and a forever-loop keyboard check for the same movement. Both can act, producing doubled speed. Choose one design. Another bug is checking a collision but forgetting to reset the falling object or update the score. State changes should be visible and ordered: detect collision, update score, reposition object, then perhaps play a sound.

Practice by building a falling-apple puzzle. The apple begins at a random x coordinate and y equals 160, falls until it touches the basket, and then returns to the top while a score variable increases. Add a timer-based challenge and a condition that ends play after 20 seconds. Test that the score cannot increase while the apple is being reset.

Check yourself: Why is an exact floating-point comparison risky in a game loop? The correct answer is that accumulated arithmetic may produce a value extremely close to, but not exactly, the target, so counting events directly is more reliable.

Next, review these Scratch building blocks together and test your ability to reason about complete programs rather than isolated blocks.
LESSON,
        ],
        [
            'title' => 'Scratch Logic and Puzzles Self-Check',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to check your understanding of Scratch’s Boolean logic, conditionals, loops, sensing, and puzzle mechanics by answering five questions and justifying each answer.

Boolean expressions produce true or false values. Conditionals choose what happens based on those values, while loops control repetition. Sensing supplies live information such as key state, collisions, elapsed time, mouse position, and color contact. A complete Scratch program combines event scripts to start behavior, shared variables to represent state, and carefully timed concurrent scripts so independent tasks cooperate.

Imagine a coin-collecting game. A coin sprite falls by changing y by negative 2. A player detects the collision in a forever loop and adds one to a score variable before moving the coin back to the top. A timer script waits 30 seconds and then broadcasts “game over.” The game could accidentally double the score if both a collision event and a polling loop handle the same catch, so one script should own that responsibility.

Loop selection depends on knowledge of the work. Use repeat when the count is fixed, repeat until when a condition marks completion, and forever for continuous behavior that needs another script to stop it. A repeat-until body always runs at least once. A forever loop must yield periodically so it does not prevent other scripts from progressing. Exact comparisons with accumulated decimal values should be avoided in favor of explicit counters.

Common mistakes include a conditional whose branches overlap, a loop that never reaches its exit condition, and sensing code that changes a value before recording the event. Test boundary inputs, stop infinite programs with the red stop button or Control-C in the terminal, and keep state changes easy to trace. Good names such as score, timeRemaining, and gameOver reveal intent; names such as a and b do not.

Practice by writing pseudocode for a maze game. Include inputs from arrow keys and wall sensing, state for position and movesRemaining, a collision condition, and a stop condition. Then annotate which parts require Scratch sensing blocks and which require events, variables, and broadcasts.

Check yourself: Question 1 asks which Scratch block combines two Boolean values. The correct answer is the and or or logic block, depending on the desired relationship. Question 2 asks why a custom block can improve a wall-detection puzzle. The correct answer is that it names the behavior, hides its details, and makes the calling script easier to read.

Check yourself: Question 3 asks how many times a repeat-until body runs at minimum. The correct answer is once. Question 4 asks what the timer reporter enables. The correct answer is elapsed-time or time-limit behavior based on the program’s timer. Question 5 asks why two handlers should not both process one collision. The correct answer is that concurrent handling can score the same event twice and make behavior nondeterministic.

Next, leave Scratch’s visual blocks behind and meet the same variables, conditions, loops, and functions in the text-based language C.
LESSON,
        ],
    ],
];
