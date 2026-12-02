<?php

declare(strict_types=1);

return [
    'title' => '08 Week 5 Data Structures: Linked Lists, Hash Tables and Tries',
    'description' => 'This section covers the abstract data types and concrete structures introduced in CS50x Week 5: linked lists, hash tables and tries, along with the trade-offs between them. By the end of the section you will be able to implement each structure in C, reason about its running time, and prepare for Problem Set 5 (Inheritance and Speller).',
    'lessons' => [
        [
            'title' => 'Abstract data types, stacks, queues and linked lists',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to define an abstract data type and explain why it separates behaviour from representation; implement a singly linked list in C with insertion, search and deletion; and state the running time of each operation for arrays versus linked lists.

Week 5 opens with abstraction. An abstract data type, or ADT, describes what a type does rather than how it stores data. A stack promises push and pop and follows last in, first out. A queue promises enqueue and dequeue and follows first in, first out. The interface is fixed, so an array implementation and a linked list are interchangeable.

The linked list stores each element in its own heap allocation with a pointer to the next element. In C a node is a struct holding the value and a pointer to another node, and a head pointer marks the first element. Worked example: to prepend Alan, allocate a node, copy the string into it, set its next field to the current head, then move head to the new node. Prepending Grace the same way yields Grace, Alan. Searching for Alan starts at Grace and follows one next pointer, so search costs time proportional to list length.

Common mistakes include forgetting to advance the head when prepending, which drops the whole list, and freeing a node before saving its next pointer, which loses every element after it. Another is assuming an array's random access also applies to lists, where element three is three pointer hops away.

Your practice task is to write a C program that stores movie titles in a linked list and implements insert at head, insert at tail, find by title and delete by title. Verify that deleting the head leaves head null.

Check yourself: why is deleting from a singly linked list harder than inserting? The answer is that insertion needs only the pointer to the node before the insertion point, but deletion requires that node's previous pointer to skip the deleted node, and a singly linked list stores only forward pointers, so you must search from the head for that predecessor.

Next you will build a hash table, which supports the same dictionary promises as an array-based table but with much faster average search.
LESSON,
        ],
        [
            'title' => 'Hash tables: buckets, collisions and the Speller problem',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to explain how a hash table turns a key into a bucket index and why collisions are inevitable; implement chaining with an array of linked lists in C; and describe the interface of Problem Set 5's Speller program.

A hash table is an array of buckets plus a hash function mapping a key to an index. The function must be deterministic and should spread keys evenly. Two keys hashing to one bucket is a collision. One resolution is chaining: each bucket holds a linked list of all the keys that hashed there. Insertion prepends to that list and lookup walks only that list, so both run in expected constant time when the table is sized well.

Worked example. Suppose 26 buckets and a hash function that sums ASCII values and takes the remainder modulo 26. The word cat has letter values 99, 97 and 116, a sum of 312, and 312 modulo 26 is 0, so cat goes in bucket 0; dog sums to 314 and lands in bucket 2. The words aba, aab and baa all sum to 294, which is 8 modulo 26, so they share a chain in bucket 8. Buckets must scale with keys, or lookup degrades to linear.

Problem Set 5's Speller builds exactly this. The distribution code provides dictionary.c with prototypes for load, hash, size, check and unload, and a dictionary of 143,091 lowercase words. You implement load to insert every word, hash to choose a bucket, size to report the word count, check to report membership case-insensitively, and unload to free every node. The harness times each phase, so correctness and speed are both graded.

Common mistakes include a case-sensitive hash, so that Foo and foo land in different buckets even though check must treat them as one word, and forgetting to normalise case before hashing.

Practice task: write a C program that hashes 26,000 words into 1, 26 and 26,000 buckets, then count the longest chain in each configuration.

Check yourself: if your table has 100,000 buckets and 100,000 words, what average chain length should you expect with a well-distributed hash function, and why? The answer is about one, because each bucket receives roughly one word.

Next you will meet a structure that avoids collisions entirely and supports prefix queries in time proportional to the length of the prefix: the trie.
LESSON,
        ],
        [
            'title' => 'Tries: prefix search, autocomplete and memory trade-offs',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe how a trie stores strings character by character; implement insertion and lookup of a word in a trie of 26 children per node; and explain when a trie beats a hash table, especially for prefix queries.

A trie, also called a prefix tree, is a tree in which every edge is a character and every node represents the prefix spelled by the path from the root to it. Each node stores a flag saying whether a complete word ends there, plus pointers to its children, usually one for each of the 26 letters. Because a node's position encodes the prefix, searching never compares whole strings.

Worked example. Insert the word cat: start at the root, follow or create the child for c, then a, then t, and finally mark that node as the end of a word. Inserting car and card then reuses the shared c and a nodes and adds branches from there. A lookup of car returns true, while cab fails at b. A prefix search for ca walks only c and a and then enumerates every word below that node, yielding cat, car and card with no string comparisons at all.

That last property is why a trie beats a hash table for autocomplete and suggestion. A hash table can only test exact keys; finding all words beginning with ca would require trying every completion. A trie gives the whole set in time proportional to the prefix length plus the number of matches. The price is memory: one node per distinct prefix, far more nodes than words.

Common mistakes include forgetting to allocate the root node and forgetting to mark the final node of a word as a word. Another is assuming a trie keeps words sorted so that binary search applies.

Practice task: implement a trie in C with a node struct containing a boolean flag and an array of 26 child pointers, then insert banana, bandana, band and bath and list the words sharing the prefix ba.

Check yourself: how many characters must a lookup of bandana examine in a trie, and what happens if the final character is missing? The answer is seven character steps, one per letter, and a missing final character leaves the walk at a node with no matching child.

Next you will meet trees that keep data sorted: binary search trees and heaps.
LESSON,
        ],
        [
            'title' => 'Data structures self-check: lists, hash tables and tries',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to choose an appropriate CS50x data structure for a stated problem, state the expected running time of each operation, and identify the failure modes that cost students the most points on Problem Set 5.

Read each question and write your answer down before reading the answer that follows.

Question one: a queue is implemented with a singly linked list. What is the cost of enqueueing an item if you keep a pointer to the tail? The answer is constant time, because the node attaches to the tail in one step. Question two: what is the worst case cost of looking up a word in a hash table of N buckets? The answer is linear in the chain length, which is linear in the number of stored words in the worst case. Question three: why does the Speller specification insist that check be case-insensitive? The answer is because the dictionary stores lowercase words only, so Foo, FOO and foo must all reach the bucket holding foo.

Question four: you insert 10,000 words into a table with 100 buckets and then look up a word that is not in the dictionary. How many string comparisons are needed on average? The answer is about 100, one per word in the chain of the bucket it hashes to. Question five: what does the load factor of a hash table measure? The answer is the ratio of stored keys to buckets, and a load factor that grows too high makes chains long and lookups slow. Question six: what advantage does a trie have over a hash table for autocomplete? The answer is that a trie enumerates every key sharing a prefix in time proportional to the prefix length.

A common mistake is to answer from memory without computing anything, or to assume a linked list supports random access.

Practice task: without running any code, sketch the linked list, the 26-bucket hash table and the trie that would each hold the words cat, car, card and dog, annotating each with the operation costs.

Check yourself: which structure would you choose to implement a spell checker that must also suggest completions, and why? The answer is the trie, because prefix enumeration is cheap and exact lookup stays proportional to word length.

Having finished the linear structures, you will next meet trees that maintain sorted order and support fast predecessor and successor queries.
LESSON,
        ],
    ],
];
