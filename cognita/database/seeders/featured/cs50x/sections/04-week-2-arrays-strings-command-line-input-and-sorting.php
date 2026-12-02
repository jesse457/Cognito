<?php

declare(strict_types=1);

return [
    'title' => 'Week 2 Arrays: Strings, Command-Line Input and Sorting',
    'description' => 'This section moves from single values to collections: reading input safely, storing values in arrays, handling strings as character arrays, and sorting an array in place.',
    'lessons' => [
        [
            'title' => 'Reading Input with scanf and getchar',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to read typed input and whole lines from the keyboard, and explain why mixing the two input functions causes bugs.

The scanf function reads formatted input according to a format string. The format string describes what to read: %d for an int, %f for a double, %s for a word. Every conversion in the string needs a matching pointer argument, and scanf returns the number of items it managed to read, so you should always check it before using the values.

getchar reads one character at a time from the keyboard, which is how you capture a whole line including its spaces. The usual pattern is a small loop that reads characters into a buffer until it meets a newline, and then replaces that newline with the null terminator.

A worked example: asking for an age with scanf and the format %d reads 31 and returns 1. Asking for a name with the format %s reads only the first word, so a user typing Ada Lovelace ends up with Ada in the buffer. Switching to a getchar loop captures both words.

Common mistakes include forgetting to check the return value of scanf, and passing an int where a pointer is expected, which crashes the program.

Practice by writing a program that asks for a first name, a last name and an age, then prints them on one line.

Check yourself: why does scanf with %s stop at a space? Because the %s conversion reads a sequence of non-whitespace characters.

Next, you will store many values of the same type in a single array.
LESSON,
        ],
        [
            'title' => 'Arrays and the Array Contract',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to declare an array, index it safely, and explain the contract you must honour when you pass it to a function.

An array stores a fixed number of values of one type in contiguous memory. You declare it with a size, such as int scores equal to a brace list of 90, 85 and 78, or int scores followed by a bracket with 5 to create five zeroed slots. Indexing starts at zero, so the first element is scores zero and the fifth is scores four.

The array contract is the rule that matters most: when you pass an array to a function, C passes only a pointer to its first element. The function has no idea how long the array is, so you must also pass its length. A function that loops using an index of ten over an array of three will read memory that does not belong to it.

A worked example: a function with signature int find_max(int values[], int count) that loops from zero to count minus one and tracks the largest value. Call it with an array of five scores and the literal 5. If you forget the count and pass a wrong number, the answer is meaningless or the program crashes.

Common mistakes include the off by one error of using less than or equal to the size as the loop bound, and assuming that an array knows its own length.

Practice by writing a function that computes the average of an array of doubles and a second function that returns the index of the smallest value.

Check yourself: why must an array length be passed separately to a function? Because only a pointer to the first element is passed, so the function cannot know how many elements exist.

Next, you will handle text by treating strings as arrays of characters.
LESSON,
        ],
        [
            'title' => 'Strings, Characters and the Null Terminator',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to store and manipulate text using character arrays and the string functions in the standard library.

In C a string is an array of chars that ends with a null byte, written as a zero. Every string function relies on that terminator to know where the text stops, so a buffer that is not terminated will be read past its end.

The standard library gives you strlen to count characters, strcpy to copy one string into a buffer, strcmp to compare two strings and strcat to join them. Each of them assumes the destination buffer is large enough, which is why the safe habit is to check lengths first or to use the bounded variants such as strncpy.

A worked example: to count the vowels in a word, copy the word into a buffer, walk it with an index while the character at that index is not the null byte, and increase a counter whenever the character matches a, e, i, o or u. A word such as banana contains three a characters and therefore three vowels.

Common mistakes include forgetting space for the null terminator when sizing a buffer, and using the equality operator to compare strings instead of strcmp.

Practice by writing a function that takes a word and returns the number of characters that are vowels, and another that reverses a word into a second buffer.

Check yourself: why must a buffer for a five letter word hold six characters? Because the null terminator needs one extra slot after the five visible characters.

Next, you will order the values inside an array.
LESSON,
        ],
        [
            'title' => 'Sorting an Array with Selection Sort',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to sort an array in place with selection sort, describe why the method works, and judge its cost.

Selection sort works in passes. On each pass it scans the unsorted tail of the array to find the smallest remaining value and swaps that value into the first unsorted position. After n passes the array is in order. The algorithm uses a fixed number of swaps, exactly one per pass, which makes it attractive when swaps are expensive.

A worked example with the array 5, 3, 8, 1: the first pass finds 1 and swaps it with 5, giving 1, 3, 8, 5. The second pass finds 5 in the tail and swaps it with 3, giving 1, 3, 8, 5 with the sorted prefix of two values. After the remaining passes the array is 1, 3, 5, 8.

Check yourself, question one: how many passes does selection sort need on an array of n values? It needs n minus one passes, because the final value is already in place after the others are sorted.

Check yourself, question two: why is the inner loop limited to the unsorted tail? Because the sorted prefix already holds the smallest values, and comparing against it would disturb the order.

Check yourself, question three: what is the total number of comparisons for selection sort on n values? It is n times n minus one over two, which for n equals 4 is 6 comparisons, and the correct answer is that the count grows quadratically.

Check yourself, question four: how many swaps does selection sort perform? It performs at most n minus one swaps, one per pass, which is the correct answer.

Practice by sorting five student scores in ascending order and printing the array after every pass so you can watch the sorted prefix grow.

Next, you will compare sorting and searching methods and measure their cost.
LESSON,
        ],
    ],
];
