<?php

declare(strict_types=1);

return [
    'title' => 'Week 1 C: Compilation, Types, Functions and Control Flow',
    'description' => 'This section covers the C toolchain and the core of the language: how source code becomes a program, the basic types, how functions package work, and how conditionals and loops control it.',
    'lessons' => [
        [
            'title' => 'Compiling and Running Your First C Program',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write, compile and run a C program, and explain what the compiler and the linker actually do for you.

A C program is plain text stored in a file that ends in .c. The compiler translates that source into machine instructions, and the linker combines your object file with the library code your program calls, producing an executable you can run. The standard library is why you can print without writing assembly: the call to printf lives in a library that the linker pulls in.

Start with the smallest complete program: an include line for stdio.h, an int main function with a printf call that prints Hello, world, and a return statement of zero. A return of zero tells the shell the program finished without error. Compile with the command gcc hello.c, which produces an executable called a.out, and run it with the command ./a.out. Naming the output with the flags -o hello is tidier.

Common mistakes include forgetting the return statement, closing a string with straight quotes instead of an apostrophe style quote, and running a.out without the leading path marker, which tells the shell to look in the current directory.

Practice by writing a program that prints your name and your favourite number on separate lines, compile it, and change the output file name.

Check yourself: what does the return statement of zero mean? It means the program completed successfully.

Next, you will store values in variables and choose the right type for each one.
LESSON,
        ],
        [
            'title' => 'Variables, Types and Format Specifiers',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to declare variables, pick between the basic types, and print values with the correct format specifiers.

C is statically typed: every variable has a type fixed when you declare it, and the compiler checks that you use it consistently. The int type holds whole numbers and is at least 16 bits, usually 32. The double type holds decimal numbers with far more precision and is the default for real arithmetic. The char type holds a single character, and the string type in the standard library is not a basic type but an array of chars ended by a null byte.

Each type pairs with a format specifier when you print: %d for an int, %f for a double, and %c for a char. Using the wrong specifier is undefined behaviour, which means the program may print nonsense or crash rather than complain.

A worked example: declare int count equal to 42 and double average equal to 87.5, then print count, average and the character A using %d, %f and %c. The output is 42, 87.500000 and A. The trailing zeros on the double are normal, and you can trim them with the precision specifier %.1f.

Common mistakes include printing a double with %d, dividing two ints and expecting a decimal result, and using an int for a value that will exceed its range.

Practice by declaring a student's name length, their score and their grade letter, then print all three with matching specifiers.

Check yourself: what does the expression seven divided by two evaluate to when both are ints? It evaluates to 3, because integer division truncates the result.

Next, you will package work into functions with parameters and return values.
LESSON,
        ],
        [
            'title' => 'Functions, Parameters and Return Values',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write functions that take arguments and return results, and you will know why splitting a program into functions makes it easier to test and reuse.

A function has a return type, a name, a parameter list and a body. The return type tells the compiler what kind of value comes back; void means the function returns nothing. Parameters are local variables that receive the arguments passed at the call site. The function body computes a result and returns it, which ends the function immediately.

A worked example: a function with signature int square(int x) returns x times x. Calling it with square equal to 7 gives 49. A function with signature int add(int a, int b) returns a plus b, so add equal to 3 and 4 gives 7. If you try to use a returned value without capturing it, the result is thrown away, which is a common reason a program prints nothing.

Scope matters: variables declared inside a function are invisible outside it, so every function has to receive the data it needs through parameters. That constraint is a feature, because it makes the dependencies of each piece of work explicit.

Common mistakes include forgetting the return type in the definition, confusing a parameter with a global variable, and writing a function that both prints and returns when it would be cleaner to only return.

Practice by writing three functions: one that doubles a number, one that returns the larger of two numbers, and one that converts a score out of 100 into a letter grade.

Check yourself: what is the benefit of passing data into a function as parameters instead of using a global variable? Parameters make the dependency visible and let the function be tested with different inputs.

Next, you will make programs choose between paths and repeat work.
LESSON,
        ],
        [
            'title' => 'Conditionals and Loops in C',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to control a program with conditionals and loops, and you will be able to choose the right loop for a job.

The if statement runs a block only when a condition is true, and an else branch covers the remaining case. Conditions compare values with the equality operator written as two equals signs; a single equals sign assigns. The logical operators are and, or and not, written as double ampersand, double pipe and exclamation mark. The while loop repeats while a condition holds, the for loop repeats a counted number of times, and the do while loop runs the body once before testing the condition.

Check yourself, question one: what is the difference between a single equals sign and two equals signs in an if? A single equals sign assigns a value, while two equals signs compare, and the correct answer is that a condition must use the comparison form.

Check yourself, question two: how many times does a while loop whose condition starts false run? It runs zero times, because the condition is tested before the body, unlike a do while loop which runs at least once.

Check yourself, question three: which loop is best for summing the values of an array of known length? The for loop is best, because the number of iterations is known in advance, and the correct answer is that a counted for loop avoids the risk of forgetting to update the counter.

Check yourself, question four: why should the increment inside a for loop be written inside the header? Keeping the counter update in the loop header keeps the loop logic in one place and prevents the classic bug where the counter is never advanced.

Practice by writing a program that asks for five marks, prints their average, prints every mark above the average, and counts how many marks are below fifty.

Next, you will read input from the keyboard and store collections of values in arrays.
LESSON,
        ],
    ],
];
