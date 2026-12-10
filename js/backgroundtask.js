/**
 * Use a BackgroundTask for a computationally expensive task.
 * The task should be split into step functions which take an equal duration of less than 1ms.
 * This class uses `requestIdleCallback`, see: https://developer.mozilla.org/en-US/docs/Web/API/Background_Tasks_API
 * Thus, for DOM updates `requestAnimationFrame` should be used.
 *
 * ```javascript
 * const task = new BackgroundTask();
 * const numbers = [];
 * const update = (num) => { numbers.push(num); };
 *
 * await task
 *  .enqueue([update, 0], [update, 1])
 *  .enqueueFunc(update, 2)
 *  .enqueueFunc(update, 3)
 *  .run();
 *
 * const [x,y,z,w] = await task.map(numbers, (x, index) => x ** 2).run();
 * console.assert(x === 0 && y === 1 && z === 4 && w === 9);
 * ```
 */
export class BackgroundTask {
  #promise;
  #promiseFuncs;
  #taskHandle;
  #taskSteps;
  #stepIndex;
  #taskOutputs;
  #hurry;
  constructor() {
    this.#taskDone();
  }

  #hasSteps() {
    return this.#stepIndex < this.#taskSteps.length;
  }

  #runTaskQueue(deadline) {
    // Run #taskSteps until deadline is reached
    const hurry = deadline.didTimeout;
    const steps = this.#taskSteps;
    const outputs = this.#taskOutputs;
    let stepIdx = this.#stepIndex;
    const stepLen = steps.length;

    try {
      while (stepIdx < stepLen) {
        if (!hurry && deadline.timeRemaining() < 1) {
          break;
        }
        const step = steps[stepIdx];
        if (step.isBatch) {
          const inputs = step.inputs;
          const fn = step.fn;
          const keepOutput = step.keepOutput;
          const len = inputs.length;
          let i = step.index;
          if (hurry) {
            if (keepOutput) {
              for (; i < len; i++) {
                outputs.push(fn(inputs[i], outputs.length));
                if (this.#taskSteps !== steps) return;
              }
            } else {
              for (; i < len; i++) {
                fn(inputs[i], i);
                if (this.#taskSteps !== steps) return;
              }
            }
            step.index = i;
            stepIdx++;
          } else {
            // Process in small chunks between timeRemaining() checks
            const CHUNK = 64;
            while (i < len) {
              const end = i + CHUNK < len ? i + CHUNK : len;
              if (keepOutput) {
                for (; i < end; i++) {
                  outputs.push(fn(inputs[i], outputs.length));
                  if (this.#taskSteps !== steps) return;
                }
              } else {
                for (; i < end; i++) {
                  fn(inputs[i], i);
                  if (this.#taskSteps !== steps) return;
                }
              }
              if (i < len && deadline.timeRemaining() < 1) {
                break;
              }
            }
            step.index = i;
            if (i >= len) {
              stepIdx++;
            } else {
              break;
            }
          }
        } else {
          stepIdx++;
          const [taskFunc, taskInput] = step;
          const output = taskFunc(taskInput, outputs.length);
          if (this.#taskSteps !== steps) return;
          outputs.push(output);
        }
      }
    } catch (error) {
      if (this.#taskSteps === steps) {
        this.#stepIndex = stepIdx;
        setTimeout(() => this.#taskDone(error));
      }
      return;
    }

    this.#stepIndex = stepIdx;
    this.#scheduleRun();
  }

  #scheduleRun() {
    if (this.#hasSteps()) {
      if (this.#hurry) {
        this.#runTaskQueue({ didTimeout: true, timeRemaining: () => 0 });
      } else {
        this.#taskHandle = window.requestIdleCallback(
          (deadline) => {
            this.#taskHandle = 0;
            this.#runTaskQueue(deadline);
          },
          { timeout: 300 }
        );
      }
    } else {
      queueMicrotask(() => this.#taskDone());
    }
  }

  #taskDone(error) {
    if (this.#promise) {
      this.#promise = null;
      const [resolve, reject] = this.#promiseFuncs;
      this.#promiseFuncs = null;
      if (this.#taskHandle) {
        window.cancelIdleCallback(this.#taskHandle);
        this.#taskHandle = 0;
      }
      if (error) reject(error);
      else resolve(this.#taskOutputs);
    }
    this.#taskSteps = [];
    this.#stepIndex = 0;
    this.#taskOutputs = [];
  }

  #run() {
    this.#promise = new Promise((resolve, reject) => {
      this.#promiseFuncs = [resolve, reject];
      this.#scheduleRun();
    });
    return this.#promise;
  }

  enqueue(...taskSteps) {
    for (let i = 0; i < taskSteps.length; i++) {
      this.#taskSteps.push(taskSteps[i]);
    }
    return this;
  }

  enqueueFunc(taskFunc, data) {
    this.#taskSteps.push([taskFunc, data]);
    return this;
  }

  run(hurry) {
    this.#hurry = hurry;
    return this.#promise ?? this.#run();
  }

  map(taskInputs, mapFunc) {
    if (taskInputs.length) {
      this.#taskSteps.push({
        isBatch: true,
        keepOutput: true,
        inputs: taskInputs,
        fn: mapFunc,
        index: 0,
      });
    }
    return this;
  }

  forEach(taskInputs, iterFunc) {
    if (taskInputs.length) {
      this.#taskSteps.push({
        isBatch: true,
        keepOutput: false,
        inputs: taskInputs,
        fn: iterFunc,
        index: 0,
      });
    }
    return this;
  }

  reset(reason = "reset") {
    this.#taskDone(reason);
    return this;
  }
}
