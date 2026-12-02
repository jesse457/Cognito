<?php

declare(strict_types=1);

return [
    'title' => 'Week 4 Memory: Pointers, the Stack and the Heap',
    'description' => 'This section explains what memory is, how pointers work in C, where variables live, how to request memory at runtime, and how to avoid the classic buffer bugs.',
    'lessons' => [
        [
            'title' => 'Addresses, Pointers and the Dereference Operator',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to take the address of a variable, store it in a pointer, and change the original variable through the pointer.

Every variable lives at an address in memory. The address-of operator gives you that address, and a pointer is simply a variable that stores an address. The dereference operator reads or writes the value stored at the address a pointer holds.

A worked example: declare an int x equal to 5 and an int pointer p equal to the address of x. Printing p shows the address, and printing the value at p shows 5. Assigning 10 through p changes x itself, so printing x afterwards gives 10. Because p and x refer to the same memory, they are aliases for one value.

The ampersand in a declaration means something slightly different: in int pointer p, the star is part of the type and marks p as a pointer, while in int pointer p equal and x, the ampersand is the address-of operator. C lets you declare both in one statement.

Common mistakes include forgetting the star when declaring a pointer and then assigning a plain integer to it, and dereferencing a pointer that was never initialised.

Practice by writing a function that swaps the values of two ints through pointers and a second function that returns the larger value through a pointer parameter.

Check yourself: after changing a value through a pointer, what happens to the original variable? It changes as well, because they refer to the same memory location.

Next, you will see where variables live and how the lifetime of memory works.
LESSON,
        ],
        [
            'title' => 'The Stack, the Heap and Memory Lifetime',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to distinguish stack memory from heap memory and choose the right one for a given piece of data.

The stack holds local variables and function parameters. Memory is reserved when a function is called and released when it returns, in last in first out order. It is fast and requires no bookkeeping, but its size is limited, so a function that declares a very large local array can overflow it.

The heap is a large pool of memory that you request explicitly and release explicitly. It is the right place for data whose size is only known at runtime or whose lifetime must outlive the function that created it, such as an array sized from the user's input.

A worked example: a function that reads a count and then stores count integers must allocate on the heap, because the size is not known before the function runs. A function that computes the average of three doubles it receives as parameters can keep those values on the stack.

Common mistakes include returning the address of a local variable, which points at memory that has already been freed, and allocating heap memory that is never released.

Practice by writing one function that builds an array of ten values on the stack and another that builds an array of any requested size on the heap.

Check yourself: why is returning the address of a local variable dangerous? Because the stack frame is destroyed on return, and the correct answer is that the memory is no longer valid.

Next, you will request and release heap memory with malloc and free.
LESSON,
        ],
        [
            'title' => 'Dynamic Memory with malloc and free',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to allocate memory at runtime with malloc, fill it safely, and release it with free exactly once.

The malloc function takes a number of bytes and returns a pointer to a block of that size, or null if the request fails. You must then check the pointer before using it. The memory it returns is uninitialised, so it contains whatever was there before; calloc is the variant that also zeroes the block.

A worked example: to store five ints, request the size of five multiplied by the size of an int, cast the result to an int pointer, check that it is not null, fill the five slots, use them, and then free the block. A robust program also frees the block on every error path after the allocation succeeds.

Common mistakes include forgetting the cast on the result of malloc, losing the pointer by overwriting it with another pointer instead of saving the original in a temporary, and calling free twice on the same block, which is undefined behaviour.

Practice by writing a function that allocates an array of doubles sized by a parameter, fills it with the squares of its indices, returns the sum, and frees the memory before returning.

Check yourself: what must you check immediately after malloc returns? Whether it returned null, because the correct answer is that the request may have failed and using a null pointer crashes the program.

Next, you will see how strings live in memory and how buffer overflows happen.
LESSON,
        ],
        [
            'title' => 'Strings in Memory and Buffer Safety',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to allocate string buffers safely, copy text into them without overflowing, and explain why buffer overflows are a security problem.

Because a string is an array of chars ending in a null byte, any function that writes into a buffer must respect the buffer size. The copy function strcpy copies the whole source string, so if the source is longer than the destination it writes past the end of the buffer. The bounded version strncpy copies at most a given number of characters, but it does not add a null terminator when the source is long, so you must add one yourself.

A worked example: a buffer of ten characters can hold a nine letter word plus the null byte. Copying the word programming with strcpy writes eleven characters and overflows the buffer, while copying with a limit of nine characters and then setting the last slot to zero produces the safely truncated word programmin.

Check yourself, question one: how many bytes does a buffer of ten chars need to hold the word hello? It needs six, because the correct answer is five characters plus the null terminator.

Check yourself, question two: why does strncpy not always terminate the string? Because it copies a fixed count without checking whether it reached the end of the source, and the correct answer is that you must add the terminator yourself.

Check yourself, question three: why are buffer overflows dangerous beyond crashing? Because an attacker can overwrite adjacent memory, and the correct answer is that the overflow can be used to change program behaviour.

Check yourself, question four: what should you always do with memory obtained from malloc? Check that the request succeeded, use it only within the allocated size, and free it exactly once.

Practice by writing a safe copy function that takes a destination, its size and a source, and never writes more than the destination can hold.

Next, you will bring these ideas together in the data structures that use them.
LESSON,
        ],
    ],
];
