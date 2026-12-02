<?php

declare(strict_types=1);

return [
    'title' => 'Orientation: Computational Thinking and the CS50 Roadmap',
    'description' => 'This section introduces computational thinking, algorithms, abstraction, representations, and the progression of CS50x. Learners leave with a practical mental model for tackling programming problems and choosing the right tools in later weeks.',
    'lessons' => [
        [
            'title' => 'From Problems to Inputs and Outputs',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe computational thinking as a problem-solving process, identify the inputs and outputs of a program, and explain why representation matters before any code is written.

Computer science is about solving problems with computation. A useful model begins with inputs, which are facts or data supplied to a solution, and ends with outputs, which are results produced from those data. Between them lies an algorithm: a precise, step-by-step method for transforming the input into the output. A program is an algorithm expressed in a language that a computer can execute. The language may change, but the underlying design process remains similar.

Consider a program that recommends one lunch from a restaurant menu. The input might be a day of the week and the menu items. The output is a selected item and its price. The algorithm could be deterministic, such as choosing the first item, or it could use a random choice. Both are valid only if the specification says which behavior is desired. “Write code” is therefore too vague; the first task is to define the problem precisely.

Representation is the choice of how to encode inputs, intermediate values, and outputs. Numbers can be written in unary, decimal, or binary. The decimal number 5 is binary 00000101. Characters can be encoded with ASCII, where uppercase A has value 65, or Unicode, which supports a much larger repertoire including many emoji. A color pixel can be represented by red, green, and blue intensity values. Changing representation changes what operations are convenient.

Consider the RGB values 72, 73, and 33. Interpreted as a pixel they describe a dark yellow color. Interpreted as ASCII they spell the text “HI!”. The same numerical sequence has different meanings in different representations. Good computational thinking therefore asks what data must exist, what form is best for it, and which abstractions can hide irrelevant detail.

A common mistake is to begin by choosing a language or writing syntax. Instead, write a sentence describing the input and output, list the assumptions, and identify edge cases such as empty input or invalid input. Another mistake is to hide uncertainty in vague words such as “fast” or “user-friendly.” Replace them with testable requirements: complete within one second for 100,000 records, or reject negative counts immediately.

Practice by designing a non-programming service: a library returns books. State three inputs, three outputs, one constraint, and one edge case. Then write pseudocode that handles a requested book that is unavailable. Keep the algorithm independent of any programming language.

Check yourself: Why should representation be chosen before implementation? The correct answer is that a representation determines which data a program can store and which operations are easy or efficient, so choosing it poorly can make a correct solution unnecessarily difficult or impossible.

Next, move from defining a problem to writing a language-independent algorithm and a clearer design.
LESSON,
        ],
        [
            'title' => 'Algorithms, Pseudocode and Abstraction',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write executable pseudocode with assignments, conditionals, loops, and function calls, and you will be able to simplify a solution through abstraction.

An algorithm must be sufficiently precise that another person could carry it out without guessing. Pseudocode is the usual bridge between a human problem statement and source code. It resembles programming language syntax, but it need not compile and may use natural-language actions. Useful pseudocode has variables for values, Boolean expressions that evaluate to true or false, conditionals, loops, and functions with arguments and return values.

For example, to count how many names in a list begin with “A”, begin with counter set to 0. For each name, if its first character equals “A”, increase counter by one. After the list ends, output counter. The exact operations vary by language, but the algorithm does not. Before coding, tracing this pseudocode against a short list can expose a missing increment or an incorrect boundary.

Functions provide abstraction. A function names a useful operation, accepts inputs through parameters, and may return a result. If a procedure finds the maximum of three values, a caller need not know its internal steps. Better design exposes a small, comprehensible interface while hiding implementation details. This is the same principle behind operating systems, libraries, and even the Scratch blocks in the next section.

Abstraction should be introduced when it clarifies a concept or removes meaningful duplication, not merely to make code shorter. A function named calculateMean that secretly changes the input array would be poorly abstracted because its contract is surprising. Good names describe what a function does and what it leaves unchanged.

Consider searching a phone book. A linear algorithm checks names one by one and may require n comparisons. A binary algorithm opens the middle and repeatedly halves the candidate region, requiring about log2(n) comparisons. Both solve the same search problem, but each makes a different tradeoff in prerequisite structure and running time. Algorithm choice is part of design, not an afterthought after typing.

Common student mistakes include writing pseudocode that is really just a paragraph, using undefined variables, and “pseudocoding” so vaguely that no one can determine the order of operations. Test your pseudocode with concrete values. For the counting example, use names Ada, Bob, and Alice; the counter should progress 0, 1, 1, 2. Boundary cases matter too, including a list with zero names.

Practice by writing pseudocode for a password checker that accepts exactly eight characters, requires one digit, and rejects a previously banned password. Define each input and output, include a function for checking the digit rule, and trace one accepted and one rejected password.

Check yourself: What are the advantages of writing pseudocode before source code? The correct answer is that it separates algorithmic thinking from syntax, lets you test the logic with examples, and makes design errors easier to find before implementation complicates them.

Next, use these ideas to understand how CS50x deliberately grows from visual programming toward systems languages and then toward higher-level tools.
LESSON,
        ],
        [
            'title' => 'The CS50x Roadmap',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to map the major CS50x weeks to their core concepts, explain why C comes before Python, and select an appropriate problem-solving technique for a given task.

CS50x begins with computational thinking and Scratch in Week 0, then uses C in Weeks 1 and 2 to expose the mechanics beneath higher-level programming. Week 1 covers source code, compilation, types, variables, conditionals, loops, functions, and the command line. Week 2 covers preprocessing, compiling, assembling, linking, debugging, arrays, strings, command-line arguments, and cryptography. These are the official course topics, not merely a convenient summary.

Weeks 3 and 4 deepen the algorithmic and memory foundations. Week 3 introduces linear and binary search, bubble, selection, and merge sort, asymptotic notation, and recursion. Week 4 covers pointers, segmentation faults, dynamic allocation, stack and heap, buffer overflows, file input/output, and images. Week 5 then organizes data into queues, stacks, linked lists, trees, hash tables, and tries.

The later course broadens the toolkit. Week 6 introduces Python, including functions, arguments, return values, variables, Boolean expressions, conditionals, loops, modules, and packages. Week 7 introduces SQL, including tables, types, statements, constraints, indexes, transactions, race conditions, and injection attacks. There is also a dedicated artificial-intelligence week. Weeks 8 and 9 introduce HTML, CSS, JavaScript, and Flask, while Week 10 focuses on fun and games and the final project.

The sequence is cumulative. C first is useful not because C is the only important language, but because its explicit types, pointers, and manual control make hidden costs visible. Once those costs are understood, Python’s list handling and automatic memory management become powerful abstractions rather than magic. Likewise, SQL’s declarative queries contrast with command-by-command programming and reveal a different abstraction for working with data.

Every week follows the same rhythm: watch the lecture, attend or review the section, study the shorts and walkthroughs, solve the problem set, and seek feedback. The OpenCourseWare site describes ten problem sets and a final project. The final project can be in any language or languages, but it must solve an actual problem and draw on course lessons.

Common mistakes include treating the roadmap as a list of unrelated syntax exercises or postponing practice until a project appears. Another mistake is copying a week’s code without predicting its behavior. Set up a deliberate loop: learn a concept, implement a small variation, test edge cases, and explain why the code works. Your goal is transfer, not memorization of templates.

Practice by making a one-page study map. Put Weeks 0 through 10 in order, add one defining concept and one practical artifact to each, and mark where the final project can use each skill. Choose the tool you would use for a CSV report, an interactive website, and a numerical simulation.

Check yourself: Why is C taught before Python in CS50x? The correct answer is that C makes low-level choices such as types, memory, and loop control explicit, preparing learners to use higher-level languages with better design judgment.

Next, begin the visual programming portion of the course by learning how Scratch organizes sprites, costumes, scripts, and events.
LESSON,
        ],
        [
            'title' => 'Orientation Self-Check',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to check your understanding of computational thinking, representation, abstraction, pseudocode, and the CS50x roadmap by answering five self-check questions and explaining each answer.

Computational thinking begins with a precise problem, not a particular language. An algorithm transforms inputs into outputs, while representation determines how those values are encoded. Pseudocode tests that algorithm independently of syntax, and abstraction hides details behind a clear interface. The CS50x roadmap then builds from Scratch to C, arrays, algorithms, memory, data structures, Python, SQL, artificial intelligence, web programming, and a final project.

Consider a program that reads temperatures and reports the average. The temperatures are inputs, the computed average is an output, and the processing steps are the algorithm. Whether each temperature is stored as an integer, a floating-point value, or text is a representation choice. A function called computeAverage can hide the accumulation and division details, but it should clearly accept a collection and return its average.

The roadmap also has a deliberate progression. Scratch introduces events, variables, Boolean expressions, conditionals, loops, functions, arguments, and return values without distracting syntax. C then shows source code, compilation, types, functions, loops, and command-line work. Later languages and systems build on concepts learned earlier rather than replacing them. The final project is an opportunity to apply the accumulated ideas to a real problem.

Avoid treating a representation as neutral. If temperatures must retain fractional values, integers may discard information. Avoid treating abstraction as mere shortening: a poorly named or side-effect-heavy function makes a program harder to reason about. Also avoid skipping pseudocode and edge cases, since a precise hand trace catches logic errors before syntax or runtime errors.

Practice by writing a 150-word explanation to a classmate who asks why CS50x begins in Scratch and then uses C. Include one input-output example, one representation choice, one abstraction, and one statement about how the later weeks build on Week 1.

Check yourself: Question 1 asks which part specifies the data a program receives. The correct answer is its inputs. Question 2 asks why 72, 73, and 33 might mean different things in different programs. The correct answer is that the same numerical values encode different characters or RGB components under different representations.

Check yourself: Question 3 asks what pseudocode contributes that source code does not. The correct answer is that it tests algorithm design independently of a language’s syntax. Question 4 asks what the official CS50x sequence covers. The correct answer is Scratch, C, arrays, algorithms, memory, data structures, Python, SQL, artificial intelligence, HTML, CSS, JavaScript, Flask, and the final project. Question 5 asks why C precedes Python. The correct answer is that C exposes types, memory, and control mechanisms explicitly, making later abstractions easier to evaluate.

Next, begin Week 0 by building a Scratch scene whose sprites, costumes, scripts, and events form a small interactive program.
LESSON,
        ],
    ],
];
