<?php

declare(strict_types=1);

return [
    'title' => 'Week 3 Algorithms: Searching, Sorting and Complexity',
    'description' => 'This section treats programs as procedures: how to search a list, how different sorting methods behave, and how to reason about running time with Big O notation.',
    'lessons' => [
        [
            'title' => 'Linear Search and Binary Search',
            'type' => 'article',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to search an array with linear search and binary search, and state the precondition that binary search relies on.

Linear search walks the array from the start and stops when it finds the target or reaches the end. It always works, even on unsorted data, and in the worst case it makes n comparisons.

Binary search works only on sorted data. It looks at the middle element and discards half of the remaining array depending on whether the target is smaller or larger. It needs about the number of comparisons given by the base two logarithm of n, so on one thousand elements it takes about ten comparisons instead of a thousand.

A worked example: searching for 8 in the array 1, 3, 5, 8, 9, 12, 15. Linear search checks four elements. Binary search first looks at 8, the middle element, and succeeds immediately, having made one comparison.

Common mistakes include using binary search on an unsorted array, which can silently skip the target, and forgetting that the mid index must avoid repeating the same element when the range shrinks to two.

Practice by writing both searches, returning the index or minus one when the value is absent, and testing them on arrays of one thousand random values.

Check yourself: why does binary search require sorted data? Because it discards half the array based on an ordering comparison, and the correct answer is that ordering is the only thing that tells it which half to keep.

Next, you will compare sorting algorithms and see why their costs differ.
LESSON,
        ],
        [
            'title' => 'Bubble Sort and Selection Sort Compared',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain how bubble sort and selection sort work, and describe the situation in which bubble sort is the better choice.

Bubble sort repeatedly walks the array comparing neighbours and swapping them when they are out of order. Each pass moves the largest remaining value to the end, so the array looks increasingly sorted from the right. A useful optimisation is to stop early when a pass makes no swaps, which is the signal that the array is already sorted.

Selection sort instead finds the minimum of the unsorted tail and swaps it into place. It always performs the same number of comparisons, while bubble sort performs fewer comparisons on nearly sorted data.

A worked example: the array 5, 1, 4, 2. The first bubble pass compares 5 with 1 and swaps them, giving 1, 5, 4, 2, then swaps 5 with 4 and then 4 with 2, giving 1, 2, 4, 5. The largest value has bubbled to the end in one pass.

Common mistakes include swapping only adjacent elements in selection sort, which turns it into bubble sort, and writing a bubble sort that never terminates because the swap condition is reversed.

Practice by implementing both with a counter for comparisons and swaps, then run each on a sorted array and on a reversed array and compare the counts.

Check yourself: which of the two makes fewer comparisons on data that is already sorted? Bubble sort with the early exit, because it detects the first swap-free pass and stops.

Next, you will learn the divide and conquer idea behind merge sort.
LESSON,
        ],
        [
            'title' => 'Merge Sort and Divide and Conquer',
            'type' => 'article',
            'duration_minutes' => 40,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to trace merge sort on a small array, and explain how dividing a problem in half changes its cost.

Merge sort splits the array into two halves, sorts each half recursively and then merges the two sorted halves by repeatedly taking the smaller of the two front elements. The merge is the only part that does real work, and it is linear in the size of the array.

Because the problem halves at each step, the number of levels is the base two logarithm of n, and each level costs a linear amount of work, so the total is n times the base two logarithm of n. That is much better than the quadratic cost of selection sort once n grows.

A worked example with the array 4, 1, 3, 2. The first split gives 4, 1 and 3, 2. Each of those splits again, giving 4, 1, 3 and 2 as single values. Merging 4 and 1 gives 1, 4; merging 3 and 2 gives 2, 3; the final merge of 1, 4 and 2, 3 gives 1, 2, 3, 4.

Common mistakes include merging by always taking from the first array, and forgetting that merging needs a third array or careful index juggling.

Practice by writing a merge function that takes two sorted arrays and returns their merged result, then implement merge sort on top of it.

Check yourself: what is the cost of merge sort on n elements? It is n times the base two logarithm of n, and the correct answer is that the logarithmic number of levels each do linear work.

Next, you will describe the cost of an algorithm formally with Big O notation.
LESSON,
        ],
        [
            'title' => 'Big O Notation and Choosing an Algorithm',
            'type' => 'quiz',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to write the Big O complexity of common operations and use it to choose between algorithms for a given input size.

Big O notation describes how the running time grows as the input grows, ignoring constants and lower order terms. Linear search and selection sort are O of n. Binary search is O of log n. Merge sort is O of n log n. Reading an array once is O of n, while accessing any single element by index is O of 1.

The practical lesson is that the constants matter less than the growth rate once n is large. At n equals 10 a quadratic algorithm is fine; at n equals 10 million it is hopeless.

Check yourself, question one: what is the complexity of searching an unsorted array of n items? It is O of n, because the correct answer is that every item may have to be checked.

Check yourself, question two: what is the complexity of a dictionary lookup with a good hash function? It is O of 1 on average, and the correct answer is that hashing replaces a linear scan with one computed position.

Check yourself, question three: why is O of n log n better than O of n squared for large inputs? Because the logarithmic factor grows far more slowly, so the correct answer is that the gap widens as n increases.

Check yourself, question four: which complexity describes reading n rows from a database into memory? It is O of n, since every row must be read, and the correct answer is that input size dominates.

Practice by estimating how long each algorithm takes for one thousand, one million and one billion items, assuming a microsecond per comparison, and compare the answers with the constants you would measure.

Next, you will look underneath the language and see how memory is actually managed.
LESSON,
        ],
    ],
];
