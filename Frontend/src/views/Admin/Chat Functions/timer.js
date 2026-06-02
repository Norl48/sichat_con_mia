import { ref } from 'vue'

export function useTimer() {
    const timer = ref('00:00:00')
    let interval = null

    const startTimer = (initialTime) => {
        const startDate = new Date(initialTime)

        const now = new Date()
        let totalSeconds = Math.floor((now - startDate) / 1000)

        stopTimer()

        interval = setInterval(() => {
            totalSeconds++

            const hours = Math.floor(totalSeconds / 3600)
            const minutes = Math.floor((totalSeconds % 3600) / 60)
            const seconds = totalSeconds % 60

            const formattedTime = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`

            timer.value = formattedTime

        }, 1000)
    }

    const stopTimer = () => {
        if (interval) {
            clearInterval(interval)
            interval = null
        }
        timer.value = '00:00:00'
    }

    return { timer, startTimer, stopTimer }
}