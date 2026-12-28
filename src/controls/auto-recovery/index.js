/**
 * Auto Block Recovery Script
 * Source: https://github.com/shimotmk/auto-block-recovery/
 * Author: shimotmk
 *
 * This script is sourced from the Auto Block Recovery repository.
 * Credit goes to shimotmk for their original implementation.
 */

import { select, subscribe, dispatch } from '@wordpress/data';
import { sprintf, __ } from '@wordpress/i18n';
import { createBlock, parse, serialize, getBlockType, isReusableBlock } from '@wordpress/blocks';

export const isInvalid = (block) => {
    const { name, isValid, validationIssues } = block;

    if (!name) {
        return false;
    }

    if (isValid || !validationIssues.length) {
        return false;
    }

    return true;
};

const recursivelyRecoverInvalidBlockList = (blocks) => {
    const currentBlocks = [...blocks];
    let isRecovered = false;
    const recursivelyRecoverBlocks = (willRecoverBlocks) => {
        willRecoverBlocks.forEach((block) => {
            if (isInvalid(block)) {
                isRecovered = true;
                const newBlock = recoverBlock(block);
                for (const key in newBlock) {
                    block[key] = newBlock[key];
                }
            }

            if (block.innerBlocks.length) {
                recursivelyRecoverBlocks(block.innerBlocks);
            }
        });
    };

    recursivelyRecoverBlocks(currentBlocks);
    return [currentBlocks, isRecovered];
};

// Refs of the synced patterns used in the given blocks, at any depth.
const getPatternRefs = (blocks) =>
    blocks.flatMap((block) => [
        ...(isReusableBlock(getBlockType(block.name)) ? [block.attributes.ref] : []),
        ...getPatternRefs(block.innerBlocks || []),
    ]);

const getPatternQuery = (ref) => ['postType', 'wp_block', { include: [ref] }];

// True once the request for a pattern has finished, even if the pattern no longer exists.
const isPatternLoaded = (ref) => select('core').hasFinishedResolution('getEntityRecords', getPatternQuery(ref));

// Returns the recovered blocks of a pattern, or null when there is nothing to recover.
const getRecoveredPattern = (ref) => {
    // Undefined while the pattern is loading and after it was deleted. parse() throws on undefined.
    const content = select('core').getEntityRecords(...getPatternQuery(ref))?.[0]?.content?.raw;

    // The saved content stays invalid until the pattern is saved, so do not overwrite edits made since then.
    if (!content || select('core').hasEditsForEntityRecord('postType', 'wp_block', ref)) {
        return null;
    }

    const [recoveredBlocks, isRecovered] = recursivelyRecoverInvalidBlockList(parse(content));
    return isRecovered ? recoveredBlocks : null;
};

// start recovery blocks
export const recoverBlocks = (allBlocks, invalidBlock) => {
    return allBlocks.map((block) => {
        const currentBlock = block;

        if (currentBlock.innerBlocks && currentBlock.innerBlocks.length) {
            const newInnerBlocks = recoverBlocks(currentBlock.innerBlocks, invalidBlock);
            if (newInnerBlocks.some((InnerBlock) => InnerBlock.recovered)) {
                currentBlock.innerBlocks = newInnerBlocks;
                currentBlock.replacedClientId = currentBlock.clientId;
                currentBlock.recovered = true;
            }
        }

        if (isInvalid(currentBlock)) {
            invalidBlock();
            const newBlock = recoverBlock(currentBlock);
            newBlock.replacedClientId = currentBlock.clientId;
            newBlock.recovered = true;
            // consoleMessage(currentBlock);
            return newBlock;
        }

        return currentBlock;
    });
};

// Recovers one block.
export const recoverBlock = ({ name, attributes, innerBlocks }) => {
    return createBlock(name, attributes, innerBlocks);
};

// console message
const consoleMessage = (block) => {
    const message =
        '%c' +
        __('Notice: ', 'zoloblocks') +
        block.name +
        __(' was auto recovery.', 'zoloblocks') +
        '\n' +
        __('Please check this page in preview and update this page.', 'zoloblocks');

    //eslint-disable-next-line no-console
    console.log(message, 'width: 100%; padding: 6px 12px; background-color: #fef8ee; color: #1e1e1e;');
};

export const autoRecovery = () => {
    // Synced patterns that were still loading during the last check.
    let pendingPatterns = [];

    const checkInvalid = () => {
        let recoveredCount = 0;
        const allBlocks = select('core/block-editor').getBlocks();

        // Function to handle invalid block recovery
        const handleInvalidBlock = () => {
            recoveredCount++;
        };

        // Recover synced patterns
        const patternRefs = [...new Set(getPatternRefs(allBlocks))];
        const recoveredPatterns = patternRefs.map((ref) => ({ ref, blocks: getRecoveredPattern(ref) })).filter(({ blocks }) => blocks);
        pendingPatterns = patternRefs.filter((ref) => !isPatternLoaded(ref));

        recoveredPatterns.forEach(({ ref, blocks }) => {
            handleInvalidBlock();
            dispatch('core')
                .editEntityRecord('postType', 'wp_block', ref, {
                    content: serialize(blocks),
                })
                .catch((error) => console.error('Error updating reusable block:', error));
        });

        // Recover invalid blocks
        const mainBlocks = recoverBlocks(allBlocks, handleInvalidBlock);

        // Process each recovered block
        mainBlocks.forEach((block) => {
            if (block.recovered && block.replacedClientId) {
                // Replace the invalid block with the recovered block
                dispatch('core/block-editor').replaceBlock(block.replacedClientId, block);
            }
        });

        // Show a notice if any blocks were recovered
        // if (recoveredCount > 0) {
        //     dispatch('core/notices').createNotice(
        //         'info',
        //         sprintf(__('%s Block%s Recovered', 'zoloblocks'), recoveredCount, recoveredCount === 1 ? '' : 's'),
        //         {
        //             type: 'snackbar',
        //             isDismissible: true,
        //         }
        //     );
        // }
    };

    let content = false;

    subscribe(() => {
        const temporaryContent = select('core/editor').getEditedPostContent();
        const hasNewContent = content !== temporaryContent;

        // A pattern that finishes loading does not change the post content, so check for it separately.
        if (select('core').getEntityRecords('postType', 'wp_block') !== null && (hasNewContent || pendingPatterns.some(isPatternLoaded))) {
            content = temporaryContent;
            checkInvalid();
        }
    });
};
