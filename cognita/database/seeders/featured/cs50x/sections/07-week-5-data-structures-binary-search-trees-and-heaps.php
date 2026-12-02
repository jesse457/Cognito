<?php

declare(strict_types=1);

return [
    'title' => '09 Week 5 Data Structures: Binary Search Trees and Heaps',
    'description' => 'This section continues CS50x Week 5 with trees: the binary search tree property, traversal and deletion, then heaps and priority queues. By the end of the section you will be able to implement and reason about ordered and priority-based structures and judge when a tree is worth its overhead.',
    'lessons' => [
        [
            'title' => 'Trees and the binary search tree property',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to define the terms root, node, child, leaf, depth and height; state the binary search tree property; and insert and search in a binary search tree.

A tree is a hierarchy in which each node has at most one parent but may have many children. The topmost node is the root, the nodes directly below a node are its children, and a node with no children is a leaf. The depth of a node counts the edges from the root to it, and the height of a tree counts the edges on the longest path from the root to a leaf. A binary tree gives every node at most two children, left and right.

A binary search tree adds an ordering rule: in every node's left subtree all keys are smaller, and in its right subtree all keys are larger. The rule holds recursively, so an in-order traversal recovers the sorted order. Worked example: insert the keys 8, 3, 10, 1, 6, 14, 4, 7 and 13. The key 8 becomes the root; 3 becomes its left child and 10 its right child; 1 and 6 become the children of 3; 14 the right child of 10; 4 and 7 the children of 6; and 13 the left child of 14.

Search then costs one comparison per level. Looking for 4 compares it with 8, then 3, then 6, then 4 and finds it in four comparisons. Looking for 5 compares with 8, 3 and 6 and finds no child of 6 named 5, so it is absent. The cost of a search is the height of the tree, logarithmic only when the tree stays balanced.

Common mistakes include writing comparisons with the wrong direction, so equal or smaller keys go right, and inserting duplicates without deciding a rule. Another is assuming every binary search tree is balanced.

Your practice task is to implement insert and search for an integer binary search tree in C, then insert the nine keys above and print the tree level by level. Predict the height first.

Check yourself: what is the height of the tree built above, and why does that matter? The answer is 4, because the longest path such as 8, 10, 14, 13 contains four nodes, so a search needs at most four comparisons.

Next you will traverse this tree in every order and delete nodes from it.
LESSON,
        ],
        [
            'title' => 'Traversal, deletion and the shape of a tree',
            'type' => 'video',
            'duration_minutes' => 35,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to perform pre-order, in-order and post-order traversals; delete a node from a binary search tree in all three cases; and implement the predecessor and successor functions.

A traversal visits every node in a defined order. Pre-order visits the node, then its left subtree, then its right subtree. In-order visits the left subtree, then the node, then the right subtree, and on a binary search tree this yields the keys in sorted order. Post-order visits the left subtree, then the right subtree, then the node, the order you need when freeing a tree, because children must be destroyed before their parent.

Worked example: on the tree from the previous lesson, the in-order traversal visits 1, 3, 4, 6, 7, 8, 10, 13 and 14, while the pre-order traversal visits 8, 3, 1, 6, 4, 7, 10, 14 and 13. Deletion is delicate because a node may have zero, one or two children. A leaf is simply unlinked and freed. A node with one child is replaced by that child, since the child's subtree still satisfies the ordering rule. A node with two children needs a substitute: the in-order successor, the leftmost node of its right subtree. Deleting 3 from the tree, the successor of 3 is 4, the smallest key in 3's right subtree. Copy 4's value into the node that held 3, then delete the original node holding 4, which was a leaf. The tree now has 8 at the root, 1 and 10 as its children, 4 and 7 around 6, and 13 under 14.

The predecessor is the mirror image: the rightmost node of the left subtree. Common mistakes include freeing the successor node before copying its value, which loses data, and forgetting to update the parent's child pointer, which leaves a dangling pointer. Students also forget to check for a null tree.

Your practice task is to write recursive in-order, pre-order and post-order printers in C, then implement delete for a binary search tree of strings.

Check yourself: why is in-order traversal the natural traversal for deletion? The answer is that the in-order successor is the nearest key that can replace the deleted one without breaking the ordering rule, and it has at most one child, so it can be removed safely.

Next you will meet a different kind of tree, one that keeps the smallest element at the top: the heap.
LESSON,
        ],
        [
            'title' => 'Heaps, priority queues and heap sort',
            'type' => 'article',
            'duration_minutes' => 30,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to describe the heap property and the shape of a complete binary tree; implement insert and extract-min on a binary heap stored in an array; and explain why heap sort runs in n log n time.

A heap is a complete binary tree with an ordering rule on each node. In a min-heap every node's key is at most its children's, so the smallest element is always at the root; a max-heap reverses that relation. A complete tree fills every level except possibly the last, so a heap can be stored in a plain array with no pointers at all.

Worked example. Store the min-heap in an array with zero-based indices. The parent of index i sits at (i - 1) divided by 2, and the children of i sit at 2i + 1 and 2i + 2. Insert 4 into the empty array at index 0. Insert 10 at index 1; it exceeds its parent 4, so no swap is needed and the array is 4, 10. Insert 3 at index 2; it is smaller than its parent 4, so swap to get 3, 10, 4. Insert 1 at index 4; it is smaller than its parent 10, so swap to get 3, 1, 4, 5, 10, then swap with the root to get 1, 3, 4, 5, 10.

Extracting the minimum removes the root, moves the last element to the root and sifts it down until the heap property holds again. This makes a heap the natural implementation of a priority queue. Heap sort builds a max-heap from an unsorted array and then repeatedly moves the root to the end of the unsorted region, producing a sorted array in n log n time.

Common mistakes include mixing up one-based and zero-based formulas, assuming the array is sorted, and forgetting to skip the old last element when sifting down.

Your practice task is to implement a min-heap in C with insert, extract-min and a print function, insert the five values above, then extract three minima.

Check yourself: how many comparisons does inserting a key into a heap of one million elements take in the worst case? The answer is about twenty, because each sift-up step moves one level and the height of a complete tree of a million nodes is about twenty.

Next you will leave C behind and meet Python.
LESSON,
        ],
        [
            'title' => 'Trees and heaps self-check',
            'type' => 'quiz',
            'duration_minutes' => 25,
            'content' => <<<'LESSON'
By the end of this lesson you will be able to reason about the shape of a binary search tree and choose between a tree, a heap and a hash table.

Answer each question before reading the answer that follows.

Question one: a binary search tree contains the keys 2, 5, 8 and another 5. What happens when the second 5 is inserted? The answer depends on your duplicate rule; a common rule sends equal keys right, so the tree holds two nodes with key 5. Question two: what is the height of a tree built by inserting 1, 2, 3, 4 and 5 in order? The answer is 5, because each key becomes the right child of the previous one, so the tree becomes a list. Question three: why does an in-order traversal produce sorted output? The answer is that the ordering rule puts all smaller keys left and all larger keys right, recursively.

Question four: which traversal order frees a tree without leaking memory? The answer is post-order, because children are destroyed before the node itself. Question five: in a min-heap array, where is the parent of the element at index 6? The answer is index 2, because the parent index is (6 - 1) divided by 2. Question six: how many comparisons does extracting the minimum from a heap of n elements take? The answer is logarithmic in n, since the sifted element moves at most one level per step. Question seven: why is a heap not suitable for finding the second smallest element? The answer is that the heap property only guarantees the smallest element is at the root; the second smallest may be anywhere among the root's children.

A common mistake is to assume a binary search tree is automatically balanced, and another is to reuse one-based heap formulas in zero-based code.

Practice task: draw a binary search tree for the keys 50, 30, 70, 20, 40, 60 and 80, then convert it into a min-heap array.

Check yourself: which structure would you use for a system that must always process the most urgent pending task next, and why? The answer is a min-heap used as a priority queue, because the minimum is always at the root and extracts in logarithmic time.

Next you will switch to Python and see how the same ideas are expressed with far less syntax.
LESSON,
        ],
    ],
];
