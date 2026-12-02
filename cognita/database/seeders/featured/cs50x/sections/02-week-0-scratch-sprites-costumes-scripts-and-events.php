<?php

declare(strict_types=1);

return [
    'title' => 'Week 0 Scratch: Sprites, Costumes, Scripts and Events',
    'description' => 'This section introduces Scratch’s stage, sprites, coordinates, costumes, scripts, and event model. Learners build and animate a small interactive scene and gain an intuition for how programs are organized around events.',
    'lessons' => [
        [
            'title' => 'The Stage, Sprites and Coordinates',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to navigate the Scratch editor, position sprites using the stage coordinate system, and explain how the stage, sprite list, palette, scripting area, and costumes area work together.

Scratch separates a project into a stage and one or more sprites. The stage is the visible world where the program appears. Each sprite is an independent object with its own scripts, costumes, position, direction, size, and variables. The sprite pane lists those objects, the block palette supplies commands, the scripting area holds the scripts for the selected sprite, and the stage displays the result. Selecting a different sprite changes which scripts and costumes you can edit.

The stage uses Cartesian coordinates. The center is x equals 0 and y equals 0. Horizontal positions range from negative 240 at the left to positive 240 at the right; vertical positions range from negative 180 at the bottom to positive 180 at the top. Therefore, a sprite at x equals 0, y equals 0 sits at the center. Moving up increases y, while moving right increases x. Scratch’s y direction matches the usual mathematical convention, which is worth remembering because some graphical systems use the opposite orientation.

A sprite can be moved explicitly with blocks such as “go to x: 0 y: 0,” “move 10 steps,” or “change x by 5.” Direction controls which way “move steps” travels: 90 means right, 0 means up, and negative 90 means left. The rotate control changes appearance, whereas the direction setting affects movement. Confusing the two can make a sprite appear to travel in an unexpected direction.

Imagine placing a spaceship at x equals 0, y equals 80 and a target at x equals 160, y equals negative 40. The spaceship first changes y by negative 120, reaching negative 40, then changes x by 160, reaching the target’s horizontal coordinate. This two-step movement illustrates that positions are independent numeric values; a sprite does not need to travel in one diagonal command.

Common mistakes include deleting the default cat and being unable to find its script, assuming every sprite shares one script list, and using 0 degrees to mean right. Avoid these by keeping a clear sprite name, checking the selected sprite before editing, and using the direction indicator to verify orientation. Save early and often so a click does not discard work.

Practice by creating three sprites: a player, an obstacle, and a goal. Place them at meaningful coordinates, then write scripts that position each one at startup without changing any other sprite. Verify their positions through the “x position” and “y position” reporters.

Check yourself: A sprite starts at the center of the stage. What are its coordinates? The correct answer is x equals 0 and y equals 0.

Next, give each sprite a visual identity and animate it by switching among its costumes.
LESSON,
        ],
        [
            'title' => 'Costumes, Animation and Visual State',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to create multiple costumes for a sprite, switch between them with a script, and design an animation whose visual state corresponds to the program’s state.

A costume is one complete image associated with a sprite. A character might have a neutral face, a smiling face, a surprised face, and separate walking or jumping poses. The costume pane can add, duplicate, delete, paint, and rename these images. Although the thumbnail looks like a frame, each costume is a distinct asset that Scratch can display or hide. A costume named “costume1” is technically valid but gives a reader no useful information.

Costumes provide several techniques. Switching costumes creates frame-by-frame animation. Showing one costume and hiding another can replace an object’s appearance entirely. Large costumes can also form a backdrop for the stage, although a backdrop is conceptually different from a sprite because it fills the stage rather than behaving as an independent game object.

A simple walk cycle can use costumes named “walk1,” “walk2,” “walk3,” and “walk4.” When the right arrow is held, the script changes to “walk2,” waits 0.1 seconds, changes to “walk3,” waits again, and continues. Because switching a costume changes the image immediately, waiting between switches determines the apparent frame rate. Twenty switches per second may look rapid, while one switch every 0.2 seconds produces a deliberately stepped animation.

Visual state should communicate meaning. A traffic-light sprite might use red, yellow, and green costumes, with a variable or script controlling which one is shown. A player’s costume can reflect collected items or damaged health. If appearance is merely decorative, the animation can run independently. If appearance represents state, the code that changes the state should also change the costume, ideally through a named function or a clear script.

Common mistakes include animating the wrong sprite because the wrong thumbnail is selected, duplicating images so heavily that the costume pane becomes hard to navigate, and using “wait 1 seconds” for every animation frame. One second per frame makes animation painfully slow. Another mistake is changing a costume but forgetting that only one costume is shown at a time for that sprite.

Practice by giving a balloon three states: floating, caught, and popped. Use costume names that describe those states and add a script that switches from floating to caught when a key is pressed. Describe aloud why the costume is program state rather than just decoration.

Check yourself: What is the key difference between a sprite and a stage backdrop? The correct answer is that a sprite is an independent object with its own position and scripts, whereas a backdrop is an image associated with the stage itself.

Next, connect sprites and stage behavior to the event scripts that determine when each action begins.
LESSON,
        ],
        [
            'title' => 'Scripts, Events and Concurrent Programs',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to attach event scripts to sprites and the stage, coordinate multiple concurrent scripts, and explain why “when green flag clicked” establishes a common program start.

An event is a signal that starts a script. The green-flag event starts a program and is usually used to reset state. Other events include a key pressed, a sprite clicked, a broadcast received, a timer, or a sound. Events give a program its structure: instead of placing every command in one long sequence, you describe which conditions should initiate each behavior. A player sprite might have one script for movement and another for jumping, each beginning with its own event.

The “when green flag clicked” script should establish the initial state. It can set the score to zero, show a starting costume, move the sprite to a known position, and make the sprite visible. Other scripts then respond during play. This separation makes the program easier to reason about because setup, input, and ongoing behavior are visible in distinct scripts rather than mixed in a single chain.

Scratch supports concurrency: several scripts can be active at the same time. Each sprite’s scripts cooperate by scheduling blocks that run until they wait, yield, or finish. A “forever” loop with a motion block can run continuously while another sprite’s script responds to a key. Broadcasts allow one script to signal many listeners: the announcer broadcasts “start,” and each object receives it and begins its own task. Broadcast-and-wait, unlike ordinary broadcast, pauses the sender until receivers finish.

Order matters because scripts share variables and the stage. If a sprite moves before another script has initialized its position, the result depends on scheduling. Prefer explicit initialization in green-flag scripts and communicate important milestones with broadcasts. Also remember that “wait” means pause this script, not necessarily freeze the whole project.

A common event bug is a “when key pressed” script inside a “forever” loop. The outer loop runs constantly and the key event can repeatedly restart behavior. More commonly, pressing the key starts a separate run each time, causing several clones of the same movement action. Choose either an event-driven script or a continuous polling script deliberately, and avoid using both for the same action.

Practice by building a scene with a green-flag script that resets a player and score, a key script that moves the player, and a click script that changes the player’s costume. Add a broadcast named “level started,” and have two sprites react to it without duplicating the broadcast code.

Check yourself: Why do most Scratch projects use a green-flag script for initialization? The correct answer is that it provides one predictable event at which variables, positions, visibility, and costumes can be reset consistently.

Next, use events together with conditionals, loops, and sensing to make the scene respond intelligently to its environment.
LESSON,
        ],
        [
            'title' => 'Scratch Scenes and Events Self-Check',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to verify your understanding of Scratch’s stage, coordinates, costumes, event scripts, initialization, and concurrency by answering five questions with precise reasons.

The stage presents a coordinate-based world whose center is x equals 0 and y equals 0. A sprite owns scripts and costumes and can move independently. Costumes represent visual states and can be switched to animate behavior. Event scripts begin when a signal occurs, while concurrent scripts let several behaviors run at once. A well-designed project uses green-flag scripts to establish a predictable initial state.

Imagine a scene with a bird at x equals negative 120, y equals 60 and a worm at x equals 120, y equals negative 60. A script that changes the bird’s x by 240 places it at x equals 120, while a script that changes its y by negative 120 places it at y equals negative 60. If a bird sprite has “wing up,” “wing down,” and “caught” costumes, the program can show motion with the first two and a game result with the third.

Events make behavior modular. A green-flag script resets the score, position, and costume. A key script handles movement. A broadcast lets a stage or sprite notify other objects that a level has begun. Because scripts can overlap, initialization should occur before gameplay begins. If a sprite accidentally appears at its old location, inspect its green-flag script before changing the movement code.

Avoid three common errors. Do not assume a costume change moves a sprite; costume and position are separate properties. Do not place every action in one giant script when independent event scripts would be clearer. Do not run both a key-pressed event and a forever-loop keyboard poll for the same movement unless duplication is intentional.

Practice by drawing a Scratch project plan, not yet full code. List the sprites, their costumes, their starting coordinates, the events that trigger movement, and the green-flag resets. Add one broadcast and explain what work each receiver performs.

Check yourself: Question 1 asks which coordinate is the center of the Scratch stage. The correct answer is x equals 0 and y equals 0. Question 2 asks what distinguishes a costume from a backdrop. The correct answer is that a costume belongs to an independent sprite, while a backdrop belongs to the stage.

Check yourself: Question 3 asks why green-flag scripts normally reset state. The correct answer is that they provide a common startup event for consistent variables, positions, costumes, and visibility. Question 4 asks what concurrency allows. The correct answer is that multiple scripts can make progress in overlapping time, so initialization and communication must be designed deliberately. Question 5 asks what a broadcast does. The correct answer is it sends a named signal that receiving scripts can use to begin coordinated actions.

Next, add the decision-making and sensing machinery that transforms a static event-driven scene into an interactive game.
LESSON,
        ],
    ],
];
